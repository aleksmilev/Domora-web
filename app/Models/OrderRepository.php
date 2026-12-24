<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;
use PDOException;

final class OrderRepository
{
    /** @var callable(): int */
    private $referenceGenerator;

    /**
     * @param callable(): int|null $referenceGenerator
     */
    public function __construct(
        private Database $db,
        private Clock $clock,
        ?callable $referenceGenerator = null,
    ) {
        $this->referenceGenerator = $referenceGenerator
            ?? static fn (): int => random_int(1000000, 9999999);
    }

    /** @return array<string, mixed>|null */
    public function findByRequestId(string $id): ?array
    {
        return $this->db->one(
            'SELECT * FROM orders WHERE request_id = :id',
            ['id' => $id]
        );
    }

    /**
     * @param array<string, mixed> $order
     * @param list<array<string, mixed>> $items
     * @return array{id: int, reference: string}
     */
    public function create(array $order, array $items): array
    {
        $now = $this->clock->nowDb();
        $lastError = null;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $reference = (string) ($this->referenceGenerator)();
            if (strlen($reference) !== 7) {
                $reference = str_pad($reference, 7, '0', STR_PAD_LEFT);
            }

            try {
                $id = $this->db->insert(
                    'INSERT INTO orders (
                        reference, request_id, request_hash, status,
                        customer_name, phone, email, delivery_method,
                        city, postal_code, address, notes,
                        items_count, total_cents, ip, created_at, updated_at
                     ) VALUES (
                        :reference, :request_id, :request_hash, :status,
                        :customer_name, :phone, :email, :delivery_method,
                        :city, :postal_code, :address, :notes,
                        :items_count, :total_cents, :ip, :created_at, :updated_at
                     )',
                    [
                        'reference' => $reference,
                        'request_id' => $order['request_id'],
                        'request_hash' => $order['request_hash'],
                        'status' => $order['status'],
                        'customer_name' => $order['customer_name'],
                        'phone' => $order['phone'],
                        'email' => $order['email'],
                        'delivery_method' => $order['delivery_method'],
                        'city' => $order['city'],
                        'postal_code' => $order['postal_code'],
                        'address' => $order['address'],
                        'notes' => $order['notes'],
                        'items_count' => $order['items_count'],
                        'total_cents' => $order['total_cents'],
                        'ip' => $order['ip'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                foreach ($items as $index => $item) {
                    $this->db->insert(
                        'INSERT INTO order_items (
                            order_id, product_id, variant_id, product_slug, name, code,
                            size, quantity, unit_price_cents, regular_price_cents,
                            image_path, sort_order
                         ) VALUES (
                            :order_id, :product_id, :variant_id, :product_slug, :name, :code,
                            :size, :quantity, :unit_price_cents, :regular_price_cents,
                            :image_path, :sort_order
                         )',
                        [
                            'order_id' => $id,
                            'product_id' => $item['product_id'],
                            'variant_id' => $item['variant_id'],
                            'product_slug' => $item['product_slug'],
                            'name' => $item['name'],
                            'code' => $item['code'],
                            'size' => $item['size'],
                            'quantity' => $item['quantity'],
                            'unit_price_cents' => $item['unit_price_cents'],
                            'regular_price_cents' => $item['regular_price_cents'],
                            'image_path' => $item['image_path'],
                            'sort_order' => $index,
                        ]
                    );
                }

                $this->db->insert(
                    'INSERT INTO order_events (
                        order_id, admin_user_id, type, from_status, to_status, created_at
                     ) VALUES (
                        :order_id, NULL, \'created\', NULL, \'placed\', :created_at
                     )',
                    [
                        'order_id' => $id,
                        'created_at' => $now,
                    ]
                );

                return ['id' => $id, 'reference' => $reference];
            } catch (PDOException $e) {
                $lastError = $e;
                if ($e->getCode() !== '23000' && (string) $e->getCode() !== '23000') {
                    throw $e;
                }
                $msg = $e->getMessage();
                // Retry only on reference uniqueness; request_id races are handled by the caller.
                if (!str_contains($msg, 'uq_orders_reference')) {
                    throw $e;
                }
            }
        }

        throw $lastError ?? new \RuntimeException('Could not allocate a unique order reference.');
    }
}
