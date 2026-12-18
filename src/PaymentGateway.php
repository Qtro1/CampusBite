<?php
declare(strict_types=1);

namespace CampusBite;

use PDO;

final class PaymentGateway
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function verify(string $reference, ?string $result = null): array
    {
        return $this->pdo->inTransaction()
            ? $this->verifyInsideTransaction($reference, $result)
            : $this->inTransaction(fn (): array => $this->verifyInsideTransaction($reference, $result));
    }

    public function webhook(string $reference, string $result): array
    {
        return $this->verify($reference, $result);
    }

    private function verifyInsideTransaction(string $reference, ?string $result): array
    {
        $find = $this->pdo->prepare('SELECT p.*, o.status AS order_status FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.reference = ?');
        $find->execute([$reference]);
        $payment = $find->fetch();
        if (!$payment) {
            throw new HttpException(404, 'Payment reference was not found.', 'payment_not_found');
        }
        if ($result !== null && !in_array($result, ['success', 'failed'], true)) {
            throw new HttpException(400, 'Payment result must be success or failed.', 'invalid_payment_result');
        }
        if ($payment['status'] === 'PENDING' && $result !== null) {
            $newStatus = $result === 'success' ? 'SUCCEEDED' : 'FAILED';
            $update = $this->pdo->prepare('UPDATE payments SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND status = ?');
            $update->execute([$newStatus, $payment['id'], 'PENDING']);
            if ($newStatus === 'SUCCEEDED') {
                $this->pdo->prepare("UPDATE orders SET status = 'CONFIRMED' WHERE id = ? AND status = 'PENDING_PAYMENT'")->execute([$payment['order_id']]);
            } else {
                $this->releaseOrder((int) $payment['order_id']);
            }
        }
        $find->execute([$reference]);
        $payment = $find->fetch();
        $payment['order_status'] = $this->orderStatus((int) $payment['order_id']);
        return $payment;
    }

    private function releaseOrder(int $orderId): void
    {
        $this->pdo->prepare("UPDATE orders SET status = 'CANCELLED' WHERE id = ? AND status = 'PENDING_PAYMENT'")->execute([$orderId]);
        $this->pdo->prepare(
            'UPDATE menu_items SET stock = stock + (SELECT oi.quantity FROM order_items oi WHERE oi.order_id = ? AND oi.menu_item_id = menu_items.id)
             WHERE id IN (SELECT menu_item_id FROM order_items WHERE order_id = ?)'
        )->execute([$orderId, $orderId]);
        $this->pdo->prepare('UPDATE pickup_slots SET reserved = reserved - 1 WHERE id = (SELECT slot_id FROM orders WHERE id = ?) AND reserved > 0')->execute([$orderId]);
    }

    private function orderStatus(int $orderId): string
    {
        $statement = $this->pdo->prepare('SELECT status FROM orders WHERE id = ?');
        $statement->execute([$orderId]);
        return (string) $statement->fetchColumn();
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
