<?php
declare(strict_types=1);

use CampusBite\AppFactory;
use CampusBite\Database;
use CampusBite\HttpException;
use CampusBite\PaymentGateway;
use CampusBite\SmsGateway;

require dirname(__DIR__) . '/src/bootstrap.php';

$passed = 0;
$failed = 0;

function check(bool $condition, string $message): void
{
    global $passed, $failed;
    if (!$condition) {
        $failed++;
        fwrite(STDERR, "FAIL: {$message}\n");
        return;
    }
    $passed++;
    fwrite(STDOUT, "PASS: {$message}\n");
}

function expectHttpError(callable $callback, int $status, string $message): void
{
    try {
        $callback();
        check(false, $message);
    } catch (HttpException $exception) {
        check($exception->status === $status, $message);
    }
}

function httpRequest(string $url, string $method = 'GET', ?array $body = null): array
{
    $headers = ['Content-Type: application/json'];
    $options = ['method' => $method, 'ignore_errors' => true, 'timeout' => 3, 'header' => implode("\r\n", $headers)];
    if ($body !== null) {
        $options['content'] = json_encode($body, JSON_THROW_ON_ERROR);
    }
    $response = file_get_contents($url, false, stream_context_create(['http' => $options]));
    if ($response === false) {
        throw new RuntimeException("HTTP request failed: {$url}");
    }
    preg_match('/HTTP\/\S+ (\d+)/', $http_response_header[0] ?? '', $matches);
    return [(int) ($matches[1] ?? 0), json_decode($response, true, 512, JSON_THROW_ON_ERROR)];
}

$unitPath = sys_get_temp_dir() . '/campusbite-unit-' . bin2hex(random_bytes(5)) . '.sqlite';
$httpPath = sys_get_temp_dir() . '/campusbite-http-' . bin2hex(random_bytes(5)) . '.sqlite';

try {
    putenv('CAMPUSBITE_DB=' . $unitPath);
    $app = AppFactory::create();
    $app['database']->reset();
    $menu = $app['menu']->list();
    check(count($menu) >= 5, 'TC-01 menu seeds dishes from campus vendors');

    $slots = $app['slots']->list();
    $fullSlot = array_values(array_filter($slots, static fn (array $slot): bool => $slot['starts_at'] === '12:15'))[0] ?? null;
    check($fullSlot !== null && (int) $fullSlot['remaining'] === 0, 'TC-02 the seeded 12:15 pickup window is full at 5/5');

    $openSlot = array_values(array_filter($slots, static fn (array $slot): bool => (int) $slot['remaining'] > 0))[0];
    expectHttpError(
        fn () => $app['orders']->create(['slot_id' => $fullSlot['id'], 'items' => [['menu_item_id' => $menu[0]['id'], 'quantity' => 1]]]),
        409,
        'CR-02 full pickup slots reject new orders'
    );
    $stockBefore = (int) $menu[0]['stock'];
    $order = $app['orders']->create(['slot_id' => $openSlot['id'], 'channel' => 'card', 'items' => [['menu_item_id' => $menu[0]['id'], 'quantity' => 2]]]);
    $freshMenu = $app['menu']->list();
    $itemAfter = array_values(array_filter($freshMenu, static fn (array $item): bool => (int) $item['id'] === (int) $menu[0]['id']))[0];
    check((int) $itemAfter['stock'] === $stockBefore - 2, 'TC-03 order reservation atomically decrements stock by requested quantity');

    $firstVerify = $app['payments']->verify($order['payment']['reference'], 'success');
    $secondVerify = $app['payments']->verify($order['payment']['reference'], 'success');
    check($firstVerify['status'] === 'SUCCEEDED' && $secondVerify['status'] === 'SUCCEEDED', 'TC-04 payment verification and re-sync are idempotent');
    $app['orders']->updateStatus($order['id'], 'PREPARING');
    $app['orders']->updateStatus($order['id'], 'READY');
    $sms = $app['sms']->list();
    check(count($sms) === 1 && $sms[0]['pickup_code'] === $order['pickup_code'], 'TC-05 marking READY creates one SMS with the order pickup code');
    $smsGateway = new SmsGateway($app['database']->pdo());
    $smsGateway->sendPickupAlert($order['id']);
    check(count($app['sms']->list()) === 1, 'TC-06 SMS outbox uniqueness prevents duplicate pickup alerts');

    $secondSlot = $app['slots']->list();
    $availableSlot = array_values(array_filter($secondSlot, static fn (array $slot): bool => (int) $slot['remaining'] > 0))[0];
    $failedOrder = $app['orders']->create(['slot_id' => $availableSlot['id'], 'channel' => 'mobile_money', 'items' => [['menu_item_id' => $menu[1]['id'], 'quantity' => 1]]]);
    $failedOrderStock = (int) array_values(array_filter($app['menu']->list(), static fn (array $item): bool => (int) $item['id'] === (int) $menu[1]['id']))[0]['stock'];
    $app['payments']->verify($failedOrder['payment']['reference'], 'failed');
    $restoredStock = (int) array_values(array_filter($app['menu']->list(), static fn (array $item): bool => (int) $item['id'] === (int) $menu[1]['id']))[0]['stock'];
    check($restoredStock === $failedOrderStock + 1, 'TC-07 declined payment releases reserved stock');

    unset($app);
    gc_collect_cycles();

    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException("Unable to reserve local test port: {$errstr}");
    }
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $port = (int) substr(strrchr($address, ':'), 1);
    $root = dirname(__DIR__);
    $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', $root];
    $pipes = [];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a']], $pipes, $root, ['CAMPUSBITE_DB' => $httpPath]);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start PHP HTTP test server.');
    }
    try {
        $health = false;
        for ($attempt = 0; $attempt < 30; $attempt++) {
            usleep(100000);
            try {
                [$status, $body] = httpRequest("http://127.0.0.1:{$port}/api/health");
                if ($status === 200 && ($body['status'] ?? '') === 'ok') {
                    $health = true;
                    break;
                }
            } catch (Throwable) {
            }
        }
        check($health, 'E2E-01 live HTTP server responds to API health check');
        [$menuStatus, $menuBody] = httpRequest("http://127.0.0.1:{$port}/api/menu");
        [$slotStatus, $slotBody] = httpRequest("http://127.0.0.1:{$port}/api/slots");
        $chosenSlot = array_values(array_filter($slotBody['slots'] ?? [], static fn (array $slot): bool => (int) $slot['remaining'] > 0))[0] ?? null;
        $chosenItem = $menuBody['items'][0] ?? null;
        check($menuStatus === 200 && $slotStatus === 200 && $chosenSlot !== null && $chosenItem !== null, 'E2E-02 HTTP menu and available pickup slots load');
        [$createStatus, $created] = httpRequest("http://127.0.0.1:{$port}/api/orders", 'POST', [
            'slot_id' => (int) $chosenSlot['id'],
            'channel' => 'mobile_money',
            'items' => [['menu_item_id' => (int) $chosenItem['id'], 'quantity' => 1]],
        ]);
        check($createStatus === 201 && isset($created['order']['payment']['reference']), 'E2E-03 HTTP checkout creates an order and sandbox payment');
        [$invalidStatus] = httpRequest("http://127.0.0.1:{$port}/api/orders", 'POST', [
            'slot_id' => (int) $chosenSlot['id'],
            'items' => ['not-an-item'],
        ]);
        check($invalidStatus === 400, 'E2E-04 malformed order item is rejected as a client error');
        [$verifyStatus, $verified] = httpRequest("http://127.0.0.1:{$port}/api/payments/verify", 'POST', ['reference' => $created['order']['payment']['reference'], 'result' => 'success']);
        check($verifyStatus === 200 && $verified['payment']['status'] === 'SUCCEEDED', 'E2E-05 HTTP payment verification confirms the order');
    } finally {
        proc_terminate($process);
        proc_close($process);
    }
} catch (Throwable $exception) {
    $failed++;
    fwrite(STDERR, 'ERROR: ' . $exception->getMessage() . "\n");
} finally {
    foreach ([$unitPath, $httpPath] as $path) {
        foreach ([$path, $path . '-shm', $path . '-wal'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

fwrite(STDOUT, "\nResults: {$passed} passed, {$failed} failed.\n");
exit($failed === 0 ? 0 : 1);
