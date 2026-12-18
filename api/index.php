<?php
declare(strict_types=1);

use CampusBite\AppFactory;
use CampusBite\HttpException;

require dirname(__DIR__) . '/src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(mixed $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function requestBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    try {
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new HttpException(400, 'Request body must be valid JSON.', 'invalid_json');
    }
    if (!is_array($decoded)) {
        throw new HttpException(400, 'Request body must be a JSON object.', 'invalid_json');
    }
    return $decoded;
}

try {
    $app = AppFactory::create();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $path = preg_replace('#^.*?/api(?:/index\.php)?#', '', $path) ?: '/';
    $path = '/' . trim($path, '/');

    if ($method === 'GET' && $path === '/menu') {
        respond(['items' => $app['menu']->list()]);
    }
    if ($method === 'GET' && $path === '/slots') {
        respond(['slots' => $app['slots']->list($_GET['date'] ?? null)]);
    }
    if ($method === 'GET' && $path === '/orders') {
        respond(['orders' => $app['orders']->list()]);
    }
    if ($method === 'POST' && $path === '/orders') {
        respond(['order' => $app['orders']->create(requestBody())], 201);
    }
    if ($method === 'PATCH' && preg_match('#^/orders/([1-9][0-9]*)/status$#', $path, $matches)) {
        $body = requestBody();
        if (!is_string($body['status'] ?? null)) {
            throw new HttpException(400, 'A status is required.', 'invalid_status');
        }
        respond(['order' => $app['orders']->updateStatus((int) $matches[1], strtoupper($body['status']))]);
    }
    if ($method === 'POST' && $path === '/payments/verify') {
        $body = requestBody();
        if (!is_string($body['reference'] ?? null)) {
            throw new HttpException(400, 'A payment reference is required.', 'invalid_reference');
        }
        if (isset($body['result']) && !is_string($body['result'])) {
            throw new HttpException(400, 'Payment result must be success or failed.', 'invalid_payment_result');
        }
        respond(['payment' => $app['payments']->verify($body['reference'], $body['result'] ?? null)]);
    }
    if ($method === 'POST' && $path === '/payments/webhook') {
        $body = requestBody();
        if (!is_string($body['reference'] ?? null) || !is_string($body['result'] ?? null)) {
            throw new HttpException(400, 'A reference and result are required.', 'invalid_webhook');
        }
        respond(['payment' => $app['payments']->webhook($body['reference'], $body['result'])]);
    }
    if ($method === 'GET' && $path === '/sms-outbox') {
        respond(['messages' => $app['sms']->list()]);
    }
    if ($method === 'POST' && $path === '/demo/reset') {
        $app['database']->reset();
        respond(['message' => 'Demo data restored.']);
    }
    if ($method === 'GET' && $path === '/health') {
        respond(['status' => 'ok']);
    }
    throw new HttpException(404, 'API endpoint was not found.', 'not_found');
} catch (HttpException $exception) {
    respond(['error' => $exception->getMessage(), 'code' => $exception->errorCode], $exception->status);
} catch (Throwable $exception) {
    error_log((string) $exception);
    respond(['error' => 'An unexpected server error occurred.', 'code' => 'internal_error'], 500);
}
