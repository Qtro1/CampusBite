<?php
declare(strict_types=1);

namespace CampusBite;

use PDO;

final class MenuService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function list(): array
    {
        return $this->pdo->query('SELECT id, vendor, name, description, price_cents, stock, active FROM menu_items WHERE active = 1 ORDER BY vendor, id')->fetchAll();
    }
}
