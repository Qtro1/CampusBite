<?php
declare(strict_types=1);

namespace CampusBite;

use PDO;

final class SlotService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function list(?string $date = null): array
    {
        $date ??= date('Y-m-d');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            throw new HttpException(400, 'Date must use YYYY-MM-DD format.', 'invalid_date');
        }

        $this->seedDate($date);
        $statement = $this->pdo->prepare(
            'SELECT id, slot_date, starts_at, ends_at, capacity, reserved, capacity - reserved AS remaining
             FROM pickup_slots WHERE slot_date = ? ORDER BY starts_at'
        );
        $statement->execute([$date]);
        return $statement->fetchAll();
    }

    private function seedDate(string $date): void
    {
        $statement = $this->pdo->prepare('INSERT OR IGNORE INTO pickup_slots (slot_date, starts_at, ends_at, capacity, reserved) VALUES (?, ?, ?, 5, ?)');
        foreach (range(12 * 60, 14 * 60 - 15, 15) as $minute) {
            $start = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
            $endMinute = $minute + 15;
            $end = sprintf('%02d:%02d', intdiv($endMinute, 60), $endMinute % 60);
            $statement->execute([$date, $start, $end, $start === '12:15' ? 5 : 0]);
        }
    }
}
