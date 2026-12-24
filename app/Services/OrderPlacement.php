<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\ConflictException;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\TooManyRequestsException;
use App\Models\OrderRepository;
use PDOException;

final class OrderPlacement
{
    public function __construct(
        private Database $db,
        private OrderRepository $orders,
        private CartQuote $quote,
        private RateLimiter $limiter,
        private OrderNotifier $notifier,
        private Logger $log,
        private Clock $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $json
     * @return array{reference: string, created: bool}
     */
    public function place(array $json, string $ip): array
    {
        $ipKey = RateLimiter::ipKey($ip);
        $okWindow = $this->limiter->hit('order:ip:' . $ipKey . ':10m', 5, 600);
        $okDay = $this->limiter->hit('order:ip:' . $ipKey . ':1d', 20, 86400);
        if (!$okWindow || !$okDay) {
            throw new TooManyRequestsException();
        }

        $input = OrderInput::fromJson($json);

        $website = $json['website'] ?? '';
        if ($website !== null && $website !== '') {
            $this->log->info('order honeypot', ['ipKey' => $ipKey]);
            return [
                'reference' => (string) random_int(1000000, 9999999),
                'created' => false,
            ];
        }

        $hash = $input->hash();
        $existing = $this->orders->findByRequestId($input->requestId);
        if ($existing !== null) {
            if ((string) $existing['request_hash'] === $hash) {
                return [
                    'reference' => (string) $existing['reference'],
                    'created' => false,
                ];
            }
            throw new ConflictException(
                'Тази поръчка вече е изпратена. Презаредете страницата.',
                null,
                'duplicate_request'
            );
        }

        $quoted = $this->quote->quote($input->items);
        if ($quoted['unavailable'] !== []) {
            throw new HttpException(
                422,
                'item_unavailable',
                'Някои продукти вече не са налични. Прегледайте количката.',
                null,
                ['quote' => $quoted]
            );
        }
        if ($quoted['totalCents'] !== $input->quotedTotalCents) {
            throw new ConflictException(
                'Цените в количката са променени. Прегледайте ги и изпратете поръчката отново.',
                null,
                'price_changed',
                ['quote' => $quoted]
            );
        }

        $packedIp = @inet_pton($ip);
        if ($packedIp === false) {
            $packedIp = null;
        }

        $orderRow = [
            'request_id' => $input->requestId,
            'request_hash' => $hash,
            'status' => 'placed',
            'customer_name' => $input->name,
            'phone' => $input->phone,
            'email' => $input->email,
            'delivery_method' => $input->deliveryMethod,
            'city' => $input->city,
            'postal_code' => $input->postalCode,
            'address' => $input->address,
            'notes' => $input->notes,
            'items_count' => $quoted['count'],
            'total_cents' => $quoted['totalCents'],
            'ip' => $packedIp,
        ];

        $itemRows = [];
        foreach ($quoted['lines'] as $line) {
            $imagePath = null;
            if (is_string($line['imageUrl'] ?? null) && str_starts_with($line['imageUrl'], '/uploads/')) {
                $imagePath = substr($line['imageUrl'], strlen('/uploads/'));
            }
            $itemRows[] = [
                'product_id' => $line['productId'],
                'variant_id' => $line['variantId'],
                'product_slug' => $line['slug'],
                'name' => $line['name'],
                'code' => $line['code'],
                'size' => $line['size'],
                'quantity' => $line['quantity'],
                'unit_price_cents' => $line['unitCents'],
                'regular_price_cents' => $line['regularCents'],
                'image_path' => $imagePath,
            ];
        }

        try {
            $created = $this->db->transaction(function () use ($orderRow, $itemRows): array {
                return $this->orders->create($orderRow, $itemRows);
            });
        } catch (PDOException $e) {
            if ((string) $e->getCode() !== '23000' || !str_contains($e->getMessage(), 'uq_orders_request')) {
                throw $e;
            }
            $existing = $this->orders->findByRequestId($input->requestId);
            if ($existing === null) {
                throw $e;
            }
            if ((string) $existing['request_hash'] === $hash) {
                return [
                    'reference' => (string) $existing['reference'],
                    'created' => false,
                ];
            }
            throw new ConflictException(
                'Тази поръчка вече е изпратена. Презаредете страницата.',
                null,
                'duplicate_request'
            );
        }

        $orderForMail = array_merge($orderRow, [
            'id' => $created['id'],
            'reference' => $created['reference'],
        ]);

        try {
            if (!$this->notifier->sendCustomer($orderForMail, $itemRows)) {
                $this->log->warning('order customer mail failed', ['orderId' => $created['id']]);
            }
        } catch (\Throwable $e) {
            $this->log->warning('order customer mail failed', ['orderId' => $created['id']]);
        }

        try {
            if (!$this->notifier->sendShop($orderForMail, $itemRows)) {
                $this->log->warning('order shop mail failed', ['orderId' => $created['id']]);
            }
        } catch (\Throwable $e) {
            $this->log->warning('order shop mail failed', ['orderId' => $created['id']]);
        }

        $this->log->info('order placed', [
            'orderId' => $created['id'],
            'reference' => $created['reference'],
        ]);

        return [
            'reference' => $created['reference'],
            'created' => true,
        ];
    }
}
