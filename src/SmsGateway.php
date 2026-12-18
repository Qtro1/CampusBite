<?php
declare(strict_types=1);

namespace CampusBite;

use PDO;

final class SmsGateway
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function sendPickupAlert(int $orderId): void
    {
        $statement = $this->pdo->prepare(
            "INSERT OR IGNORE INTO sms_outbox (order_id, phone, pickup_code, message, status)
             SELECT o.id, s.phone, o.pickup_code, 'CampusBite order #' || o.id || ' is ready. Pickup code: ' || o.pickup_code, 'SENT'
             FROM orders o JOIN students s ON s.id = o.student_id WHERE o.id = ?"
        );
        $statement->execute([$orderId]);
    }

    public function list(): array
    {
        return $this->pdo->query('SELECT id, order_id, phone, pickup_code, message, status, created_at FROM sms_outbox ORDER BY id DESC')->fetchAll();
    }
}
