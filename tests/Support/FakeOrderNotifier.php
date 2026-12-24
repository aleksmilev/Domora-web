<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Services\OrderNotifier;

final class FakeOrderNotifier implements OrderNotifier
{
    /** @var list<array{type: string, order: array<string, mixed>, items: list<array<string, mixed>>}> */
    public array $sent = [];

    public function sendCustomer(array $order, array $items): bool
    {
        $this->sent[] = ['type' => 'customer', 'order' => $order, 'items' => $items];
        return true;
    }

    public function sendShop(array $order, array $items): bool
    {
        $this->sent[] = ['type' => 'shop', 'order' => $order, 'items' => $items];
        return true;
    }

    public function count(): int
    {
        return count($this->sent);
    }
}
