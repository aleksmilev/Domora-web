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

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one(
            'SELECT * FROM orders WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function items(int $orderId): array
    {
        return $this->db->all(
            'SELECT * FROM order_items
             WHERE order_id = :id
             ORDER BY sort_order ASC, id ASC',
            ['id' => $orderId]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function events(int $orderId): array
    {
        return $this->db->all(
            'SELECT e.*, u.name AS admin_name
             FROM order_events e
             LEFT JOIN admin_users u ON u.id = e.admin_user_id
             WHERE e.order_id = :id
             ORDER BY e.created_at ASC, e.id ASC',
            ['id' => $orderId]
        );
    }

    /**
     * @param array{status?: string, q?: string, fromUtc?: ?string, toUtcExclusive?: ?string} $filters
     */
    public function countFiltered(array $filters): int
    {
        [$where, $params] = $this->buildFilterSql($filters);
        $count = $this->db->scalar(
            'SELECT COUNT(*) FROM orders o WHERE ' . $where,
            $params
        );
        return is_numeric($count) ? (int) $count : 0;
    }

    /**
     * @param array{status?: string, q?: string, fromUtc?: ?string, toUtcExclusive?: ?string} $filters
     * @return list<array<string, mixed>>
     */
    public function listFiltered(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = $this->buildFilterSql($filters);
        $limit = max(0, $limit);
        $offset = max(0, $offset);
        return $this->db->all(
            'SELECT o.*
             FROM orders o
             WHERE ' . $where . '
             ORDER BY o.created_at DESC, o.id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset,
            $params
        );
    }

    /**
     * @param array{
     *   status: string,
     *   admin_note: string,
     *   shipment_reference: string,
     *   updated_at: string
     * } $fields
     */
    public function updateAdminFields(int $id, array $fields): void
    {
        $this->db->run(
            'UPDATE orders SET
                status = :status,
                admin_note = :admin_note,
                shipment_reference = :shipment_reference,
                updated_at = :updated_at
             WHERE id = :id',
            [
                'status' => $fields['status'],
                'admin_note' => $fields['admin_note'],
                'shipment_reference' => $fields['shipment_reference'],
                'updated_at' => $fields['updated_at'],
                'id' => $id,
            ]
        );
    }

    public function addEvent(
        int $orderId,
        ?int $adminUserId,
        string $type,
        ?string $fromStatus,
        ?string $toStatus,
    ): void {
        $this->db->insert(
            'INSERT INTO order_events (
                order_id, admin_user_id, type, from_status, to_status, created_at
             ) VALUES (
                :order_id, :admin_user_id, :type, :from_status, :to_status, :created_at
             )',
            [
                'order_id' => $orderId,
                'admin_user_id' => $adminUserId,
                'type' => $type,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'created_at' => $this->clock->nowDb(),
            ]
        );
    }

    /**
     * @param array{status?: string, q?: string, fromUtc?: ?string, toUtcExclusive?: ?string} $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildFilterSql(array $filters): array
    {
        $parts = ['1 = 1'];
        $params = [];

        $status = $filters['status'] ?? 'all';
        if ($status !== 'all') {
            $parts[] = 'o.status = :status';
            $params['status'] = $status;
        }

        $fromUtc = $filters['fromUtc'] ?? null;
        if (is_string($fromUtc) && $fromUtc !== '') {
            $parts[] = 'o.created_at >= :from_utc';
            $params['from_utc'] = $fromUtc;
        }

        $toUtcExclusive = $filters['toUtcExclusive'] ?? null;
        if (is_string($toUtcExclusive) && $toUtcExclusive !== '') {
            $parts[] = 'o.created_at < :to_utc';
            $params['to_utc'] = $toUtcExclusive;
        }

        $q = $filters['q'] ?? '';
        if (is_string($q) && $q !== '') {
            $escaped = $this->escapeLike($q);
            $like = '%' . $escaped . '%';
            $or = [
                'o.customer_name LIKE :q_name ESCAPE :esc_name',
                'o.phone LIKE :q_phone ESCAPE :esc_phone',
                'o.email LIKE :q_email ESCAPE :esc_email',
                'EXISTS (
                    SELECT 1 FROM order_items oi
                    WHERE oi.order_id = o.id
                      AND (oi.name LIKE :q_item_name ESCAPE :esc_item_name
                           OR oi.code LIKE :q_item_code ESCAPE :esc_item_code)
                 )',
            ];
            $params['q_name'] = $like;
            $params['q_phone'] = $like;
            $params['q_email'] = $like;
            $params['q_item_name'] = $like;
            $params['q_item_code'] = $like;
            $params['esc_name'] = '\\';
            $params['esc_phone'] = '\\';
            $params['esc_email'] = '\\';
            $params['esc_item_name'] = '\\';
            $params['esc_item_code'] = '\\';

            if (preg_match('/^\d{1,7}$/', $q) === 1) {
                $or[] = 'o.reference LIKE :q_ref ESCAPE :esc_ref';
                $params['q_ref'] = $escaped . '%';
                $params['esc_ref'] = '\\';
            }

            $phoneCompact = str_replace(' ', '', $q);
            if ($phoneCompact !== '') {
                // Compact match so "0888" / "088 8" hit "0888 123 456".
                $or[] = 'REPLACE(o.phone, \' \', \'\') LIKE :q_phone_compact ESCAPE :esc_phone_compact';
                $params['q_phone_compact'] = '%' . $this->escapeLike($phoneCompact) . '%';
                $params['esc_phone_compact'] = '\\';
            }

            $parts[] = '(' . implode(' OR ', $or) . ')';
        }

        return [implode(' AND ', $parts), $params];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $value
        );
    }
}
