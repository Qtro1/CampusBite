<?php
declare(strict_types=1);

namespace CampusBite;

use PDO;
use Throwable;

final class Database
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create database directory.');
        }

        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        $this->initialize();
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function transaction(callable $callback): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $callback($this->pdo);
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->exec('ROLLBACK');
            }
            throw $exception;
        }
    }

    public function reset(): void
    {
        $this->transaction(function (PDO $pdo): void {
            foreach (['sms_outbox', 'payments', 'order_items', 'orders', 'pickup_slots', 'menu_items', 'students'] as $table) {
                $pdo->exec('DELETE FROM ' . $table);
            }
            $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('students','menu_items','pickup_slots','orders','order_items','payments','sms_outbox')");
            $this->seed($pdo);
        });
    }

    private function initialize(): void
    {
        $schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
        if ($schema === false) {
            throw new \RuntimeException('Database schema could not be read.');
        }
        $this->pdo->exec($schema);
        $count = (int) $this->pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
        if ($count === 0) {
            $this->transaction(fn (PDO $pdo) => $this->seed($pdo));
        }
    }

    private function seed(PDO $pdo): void
    {
        $pdo->exec("INSERT INTO students (name, email, phone) VALUES ('Ama Mensah', 'ama@example.test', '+233200000001')");
        $items = [
            ['North Gate Kitchen', 'Jollof Rice & Chicken', 'Smoky jollof, grilled chicken, and slaw.', 3800, 12],
            ['North Gate Kitchen', 'Veggie Waakye Bowl', 'Waakye with egg, vegetables, and shito.', 3000, 8],
            ['Green Corner', 'Chicken Shawarma', 'Grilled chicken, fresh salad, and garlic sauce.', 4200, 10],
            ['Green Corner', 'Plantain & Beans', 'Ripe plantain served with red-red beans.', 2800, 7],
            ['Campus Café', 'Iced Sobolo', 'House-made hibiscus and ginger drink.', 1000, 20],
        ];
        $statement = $pdo->prepare('INSERT INTO menu_items (vendor, name, description, price_cents, stock) VALUES (?, ?, ?, ?, ?)');
        foreach ($items as $item) {
            $statement->execute($item);
        }
        $this->seedSlots($pdo, date('Y-m-d'));
    }

    private function seedSlots(PDO $pdo, string $date): void
    {
        $statement = $pdo->prepare('INSERT OR IGNORE INTO pickup_slots (slot_date, starts_at, ends_at, capacity, reserved) VALUES (?, ?, ?, 5, ?)');
        foreach (range(12 * 60, 14 * 60 - 15, 15) as $minute) {
            $start = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
            $endMinute = $minute + 15;
            $end = sprintf('%02d:%02d', intdiv($endMinute, 60), $endMinute % 60);
            $statement->execute([$date, $start, $end, $start === '12:15' ? 5 : 0]);
        }
    }
}
