<?php
declare(strict_types=1);

namespace CampusBite;

use PDO;

final class OrderService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PaymentGateway $payments,
        private readonly SmsGateway $sms
    ) {
    }

    public function create(array $payload): array
    {
        $items = $payload['items'] ?? null;
        $slotId = filter_var($payload['slot_id'] ?? null, FILTER_VALIDATE_INT);
        $channel = $payload['channel'] ?? 'card';
        if (!is_array($items) || $items === [] || !$slotId) {
            throw new HttpException(400, 'An items list and valid slot_id are required.', 'invalid_order');
        }
        if (!in_array($channel, ['card', 'mobile_money'], true)) {
            throw new HttpException(400, 'Channel must be card or mobile_money.', 'invalid_channel');
        }
        $quantities = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new HttpException(400, 'Each order item must be an object.', 'invalid_order_item');
            }
            $itemId = filter_var($item['menu_item_id'] ?? null, FILTER_VALIDATE_INT);
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
            if (!$itemId || !$quantity || $quantity < 1 || $quantity > 20) {
                throw new HttpException(400, 'Each item needs a valid menu_item_id and quantity from 1 to 20.', 'invalid_order_item');
            }
            $quantities[$itemId] = ($quantities[$itemId] ?? 0) + $quantity;
        }

        return $this->inTransaction(function () use ($quantities, $slotId, $channel): array {
            $slotQuery = $this->pdo->prepare('SELECT * FROM pickup_slots WHERE id = ?');
            $slotQuery->execute([$slotId]);
            $slot = $slotQuery->fetch();
            if (!$slot || (int) $slot['reserved'] >= (int) $slot['capacity']) {
                throw new HttpException(409, 'This pickup slot is full or unavailable.', 'slot_full');
            }

            $products = [];
            $total = 0;
            foreach ($quantities as $itemId => $quantity) {
                $query = $this->pdo->prepare('SELECT * FROM menu_items WHERE id = ? AND active = 1');
                $query->execute([$itemId]);
                $product = $query->fetch();
                if (!$product) {
                    throw new HttpException(404, "Menu item {$itemId} was not found.", 'menu_item_not_found');
                }
                if ((int) $product['stock'] < $quantity) {
                    throw new HttpException(409, 'Insufficient stock for ' . $product['name'] . '.', 'insufficient_stock');
                }
                $products[] = [$product, $quantity];
                $total += (int) $product['price_cents'] * $quantity;
            }

            $this->pdo->prepare('UPDATE pickup_slots SET reserved = reserved + 1 WHERE id = ?')->execute([$slotId]);
            $code = $this->uniquePickupCode();
            $this->pdo->prepare("INSERT INTO orders (student_id, slot_id, pickup_code, status, total_cents) VALUES (1, ?, ?, 'PENDING_PAYMENT', ?)")->execute([$slotId, $code, $total]);
            $orderId = (int) $this->pdo->lastInsertId();
            $insertItem = $this->pdo->prepare('INSERT INTO order_items (order_id, menu_item_id, item_name, unit_price_cents, quantity) VALUES (?, ?, ?, ?, ?)');
            $decrement = $this->pdo->prepare('UPDATE menu_items SET stock = stock - ? WHERE id = ? AND stock >= ?');
            foreach ($products as [$product, $quantity]) {
                $decrement->execute([$quantity, $product['id'], $quantity]);
                if ($decrement->rowCount() !== 1) {
                    throw new HttpException(409, 'Insufficient stock for ' . $product['name'] . '.', 'insufficient_stock');
                }
                $insertItem->execute([$orderId, $product['id'], $product['name'], $product['price_cents'], $quantity]);
            }

            $reference = 'CSB-' . strtoupper(bin2hex(random_bytes(6)));
            $this->pdo->prepare("INSERT INTO payments (order_id, reference, channel, status, amount_cents) VALUES (?, ?, ?, 'PENDING', ?)")->execute([$orderId, $reference, $channel, $total]);
            return [
                'id' => $orderId,
                'pickup_code' => $code,
                'status' => 'PENDING_PAYMENT',
                'total_cents' => $total,
                'slot' => $slot,
                'payment' => ['reference' => $reference, 'channel' => $channel, 'status' => 'PENDING'],
                'items' => array_map(static fn (array $entry): array => ['menu_item_id' => (int) $entry[0]['id'], 'name' => $entry[0]['name'], 'quantity' => $entry[1], 'unit_price_cents' => (int) $entry[0]['price_cents']], $products),
            ];
        });
    }

    public function list(): array
    {
        $orders = $this->pdo->query(
            'SELECT o.id, o.pickup_code, o.status, o.total_cents, o.created_at, s.slot_date, s.starts_at, s.ends_at,
                    p.reference, p.channel, p.status AS payment_status
             FROM orders o JOIN pickup_slots s ON s.id = o.slot_id LEFT JOIN payments p ON p.order_id = o.id
             WHERE o.student_id = 1 ORDER BY o.id DESC'
        )->fetchAll();
        $items = $this->pdo->prepare('SELECT item_name AS name, quantity, unit_price_cents FROM order_items WHERE order_id = ? ORDER BY id');
        foreach ($orders as &$order) {
            $items->execute([$order['id']]);
            $order['items'] = $items->fetchAll();
        }
        return $orders;
    }

    public function updateStatus(int $orderId, string $status): array
    {
        $allowedTransitions = [
            'CONFIRMED' => ['PREPARING'],
            'PREPARING' => ['READY'],
            'READY' => ['PICKED_UP'],
        ];
        return $this->inTransaction(function () use ($orderId, $status, $allowedTransitions): array {
            $query = $this->pdo->prepare('SELECT status FROM orders WHERE id = ?');
            $query->execute([$orderId]);
            $current = $query->fetchColumn();
            if ($current === false) {
                throw new HttpException(404, 'Order was not found.', 'order_not_found');
            }
            if (!in_array($status, $allowedTransitions[$current] ?? [], true)) {
                throw new HttpException(409, "Order cannot move from {$current} to {$status}.", 'invalid_order_transition');
            }
            $this->pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$status, $orderId]);
            if ($status === 'READY') {
                $this->sms->sendPickupAlert($orderId);
            }
            $query->execute([$orderId]);
            return ['id' => $orderId, 'status' => $status];
        });
    }

    private function uniquePickupCode(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $query = $this->pdo->prepare('SELECT 1 FROM orders WHERE pickup_code = ?');
            $query->execute([$code]);
            if (!$query->fetchColumn()) {
                return $code;
            }
        }
        throw new HttpException(503, 'Unable to allocate a pickup code. Please retry.', 'pickup_code_unavailable');
    }

    private function inTransaction(callable $callback): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $callback();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $exception;
        }
    }
}
