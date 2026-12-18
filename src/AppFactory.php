<?php
declare(strict_types=1);

namespace CampusBite;

final class AppFactory
{
    public static function create(): array
    {
        $path = getenv('CAMPUSBITE_DB') ?: dirname(__DIR__) . '/data/campusbite.sqlite';
        $database = new Database($path);
        $pdo = $database->pdo();
        $sms = new SmsGateway($pdo);
        $payments = new PaymentGateway($pdo);
        return [
            'database' => $database,
            'menu' => new MenuService($pdo),
            'slots' => new SlotService($pdo),
            'orders' => new OrderService($pdo, $payments, $sms),
            'payments' => $payments,
            'sms' => $sms,
        ];
    }
}
