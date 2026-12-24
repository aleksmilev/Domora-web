<?php
declare(strict_types=1);

namespace App\Services;

interface OrderNotifier
{
    /** @param array<string, mixed> $order */
    /** @param list<array<string, mixed>> $items */
    public function sendCustomer(array $order, array $items): bool;

    /** @param array<string, mixed> $order */
    /** @param list<array<string, mixed>> $items */
    public function sendShop(array $order, array $items): bool;
}
