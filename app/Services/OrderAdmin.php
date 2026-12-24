<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\ConflictException;
use App\Core\Database;
use App\Core\NotFoundException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\AuditLog;
use App\Models\OrderRepository;
use DateTimeImmutable;
use DateTimeZone;

final class OrderAdmin
{
    public const STATUSES = [
        'placed',
        'confirmed',
        'processing',
        'shipped',
        'delivered',
        'cancelled',
    ];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'placed' => 'Нова',
        'confirmed' => 'Потвърдена',
        'processing' => 'В обработка',
        'shipped' => 'Изпратена',
        'delivered' => 'Доставена',
        'cancelled' => 'Отказана',
    ];

    public function __construct(
        private Database $db,
        private OrderRepository $orders,
        private AuditLog $audit,
        private Clock $clock,
    ) {
    }

    /**
     * @return array{
     *   orders: list<array<string, mixed>>,
     *   total: int,
     *   page: int,
     *   pageSize: int
     * }
     */
    public function list(
        string $status,
        string $q,
        string $from,
        string $to,
        int $page,
    ): array {
        if (!in_array($status, array_merge(self::STATUSES, ['all']), true)) {
            $status = 'placed';
        }
        if ($status === '') {
            $status = 'placed';
        }

        $q = trim($q);
        if (mb_strlen($q, 'UTF-8') > 100) {
            $q = mb_substr($q, 0, 100, 'UTF-8');
        }
        if (str_starts_with($q, '#')) {
            $q = ltrim(substr($q, 1));
        }

        $filters = [
            'status' => $status === '' ? 'placed' : $status,
            'q' => $q,
            'fromUtc' => null,
            'toUtcExclusive' => null,
        ];

        $fromOk = $this->validYmd($from);
        $toOk = $this->validYmd($to);
        if ($fromOk && $toOk) {
            [$start, $end] = $this->clock->sofiaDateRangeUtc($from, $to);
            $filters['fromUtc'] = $start;
            $filters['toUtcExclusive'] = $end;
        } elseif ($fromOk) {
            $sofia = new DateTimeZone('Europe/Sofia');
            $startSofia = new DateTimeImmutable($from . ' 00:00:00', $sofia);
            $filters['fromUtc'] = $startSofia
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
        } elseif ($toOk) {
            $sofia = new DateTimeZone('Europe/Sofia');
            $endExclusive = (new DateTimeImmutable($to . ' 00:00:00', $sofia))
                ->modify('+1 day');
            $filters['toUtcExclusive'] = $endExclusive
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
        }

        $pageSize = (int) config('orders.page_size', 20);
        if ($pageSize < 1) {
            $pageSize = 20;
        }

        $total = $this->orders->countFiltered($filters);
        $lastPage = max(1, (int) ceil($total / $pageSize));
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $lastPage) {
            $page = $lastPage;
        }

        $offset = ($page - 1) * $pageSize;
        $rows = $total === 0
            ? []
            : $this->orders->listFiltered($filters, $pageSize, $offset);

        $orders = [];
        foreach ($rows as $row) {
            $orders[] = $this->listRow($row);
        }

        return [
            'orders' => $orders,
            'total' => $total,
            'page' => $page,
            'pageSize' => $pageSize,
        ];
    }

    /** @return array<string, mixed> */
    public function detail(int $id): array
    {
        $row = $this->orders->find($id);
        if ($row === null) {
            throw new NotFoundException('Поръчката не е намерена.');
        }
        return $this->detailFromRow($row);
    }

    /**
     * @param array<string, mixed> $json
     * @return array<string, mixed>
     */
    public function update(int $id, array $json, int $adminId, ?string $ip): array
    {
        $status = Validator::oneOf($json['status'] ?? null, self::STATUSES, 'status');
        $adminNote = Validator::text(
            $json['adminNote'] ?? '',
            'Вътрешна бележка',
            Validator::LIMITS['admin_note'],
            'adminNote',
            false
        );
        $shipmentReference = Validator::text(
            $json['shipmentReference'] ?? '',
            'Номер на пратка',
            Validator::LIMITS['shipment_reference'],
            'shipmentReference',
            false
        );
        $incomingUpdatedAt = $json['updatedAt'] ?? null;
        if (!is_string($incomingUpdatedAt) || $incomingUpdatedAt === '') {
            throw new ValidationException('Невалидна стойност.', 'updatedAt');
        }
        $incomingUpdatedAt = $this->normalizeUpdatedAt($incomingUpdatedAt);

        return $this->db->transaction(function () use (
            $id,
            $status,
            $adminNote,
            $shipmentReference,
            $incomingUpdatedAt,
            $adminId,
            $ip,
        ): array {
            $row = $this->orders->find($id);
            if ($row === null) {
                throw new NotFoundException('Поръчката не е намерена.');
            }

            $currentUpdatedAt = (string) $row['updated_at'];
            if ($currentUpdatedAt !== $incomingUpdatedAt) {
                throw new ConflictException(
                    'Записът е променен от друг потребител. Презаредете и опитайте отново.'
                );
            }

            $oldStatus = (string) $row['status'];
            $oldNote = (string) $row['admin_note'];
            $oldShipment = (string) $row['shipment_reference'];

            $statusChanged = $oldStatus !== $status;
            $noteChanged = $oldNote !== $adminNote;
            $shipmentChanged = $oldShipment !== $shipmentReference;

            if (!$statusChanged && !$noteChanged && !$shipmentChanged) {
                return $this->detailFromRow($row);
            }

            $now = $this->clock->nowDb();
            $this->orders->updateAdminFields($id, [
                'status' => $status,
                'admin_note' => $adminNote,
                'shipment_reference' => $shipmentReference,
                'updated_at' => $now,
            ]);

            if ($statusChanged) {
                $this->orders->addEvent($id, $adminId, 'status', $oldStatus, $status);
            }
            if ($noteChanged) {
                $this->orders->addEvent($id, $adminId, 'note', null, null);
            }
            if ($shipmentChanged) {
                $this->orders->addEvent($id, $adminId, 'shipment', null, null);
            }

            $ref = (string) $row['reference'];
            if ($statusChanged) {
                $summary = 'Поръчка #' . $ref . ': '
                    . self::STATUS_LABELS[$oldStatus] . ' → ' . self::STATUS_LABELS[$status];
            } elseif ($noteChanged && $shipmentChanged) {
                $summary = 'Поръчка #' . $ref . ': бележка/пратка';
            } elseif ($noteChanged) {
                $summary = 'Поръчка #' . $ref . ': бележка';
            } else {
                $summary = 'Поръчка #' . $ref . ': пратка';
            }

            $this->audit->record(
                $adminId,
                'order_update',
                'order',
                $id,
                $summary,
                $ip
            );

            $fresh = $this->orders->find($id);
            if ($fresh === null) {
                throw new NotFoundException('Поръчката не е намерена.');
            }
            return $this->detailFromRow($fresh);
        });
    }

    /** @param array<string, mixed> $row */
    private function listRow(array $row): array
    {
        $anonymized = $row['anonymized_at'] !== null;
        return [
            'id' => (int) $row['id'],
            'reference' => (string) $row['reference'],
            'createdAt' => $this->toIsoZ((string) $row['created_at']),
            'status' => (string) $row['status'],
            'name' => $anonymized ? '[анонимизирано]' : (string) $row['customer_name'],
            'phone' => $anonymized ? '' : (string) $row['phone'],
            'email' => $anonymized ? '' : (string) $row['email'],
            'deliveryMethod' => (string) $row['delivery_method'],
            'city' => $anonymized ? '' : (string) $row['city'],
            'itemsCount' => (int) $row['items_count'],
            'totalCents' => (int) $row['total_cents'],
        ];
    }

    /** @param array<string, mixed> $row */
    private function detailFromRow(array $row): array
    {
        $id = (int) $row['id'];
        $anonymized = $row['anonymized_at'] !== null;
        $uploadsRoot = rtrim((string) config('paths.uploads'), '/');

        $items = [];
        foreach ($this->orders->items($id) as $item) {
            $imagePath = $item['image_path'] !== null ? (string) $item['image_path'] : '';
            $imageUrl = null;
            if ($imagePath !== '' && is_file($uploadsRoot . '/' . ltrim($imagePath, '/'))) {
                $imageUrl = upload_url($imagePath);
            }

            $slug = (string) $item['product_slug'];
            $productUrl = $slug !== '' ? '/admin/product/' . $slug : null;

            $unit = (int) $item['unit_price_cents'];
            $qty = (int) $item['quantity'];
            $items[] = [
                'name' => (string) $item['name'],
                'code' => (string) $item['code'],
                'size' => $item['size'] !== null ? (string) $item['size'] : null,
                'quantity' => $qty,
                'unitCents' => $unit,
                'regularCents' => (int) $item['regular_price_cents'],
                'lineCents' => $unit * $qty,
                'imageUrl' => $imageUrl,
                'productUrl' => $productUrl,
            ];
        }

        $events = [];
        foreach ($this->orders->events($id) as $event) {
            $events[] = [
                'type' => (string) $event['type'],
                'fromStatus' => $event['from_status'] !== null ? (string) $event['from_status'] : null,
                'toStatus' => $event['to_status'] !== null ? (string) $event['to_status'] : null,
                'adminName' => $event['admin_name'] !== null ? (string) $event['admin_name'] : null,
                'createdAt' => $this->toIsoZ((string) $event['created_at']),
            ];
        }

        return [
            'id' => $id,
            'reference' => (string) $row['reference'],
            'createdAt' => $this->toIsoZ((string) $row['created_at']),
            'updatedAt' => (string) $row['updated_at'],
            'status' => (string) $row['status'],
            'name' => $anonymized ? '[анонимизирано]' : (string) $row['customer_name'],
            'phone' => $anonymized ? '' : (string) $row['phone'],
            'email' => $anonymized ? '' : (string) $row['email'],
            'deliveryMethod' => (string) $row['delivery_method'],
            'city' => $anonymized ? '' : (string) $row['city'],
            'postalCode' => $anonymized ? '' : (string) $row['postal_code'],
            'address' => $anonymized ? '' : (string) $row['address'],
            'notes' => $anonymized ? '' : (string) $row['notes'],
            'adminNote' => (string) $row['admin_note'],
            'shipmentReference' => (string) $row['shipment_reference'],
            'totalCents' => (int) $row['total_cents'],
            'anonymized' => $anonymized,
            'items' => $items,
            'events' => $events,
        ];
    }

    private function validYmd(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }
        $y = (int) substr($value, 0, 4);
        $m = (int) substr($value, 5, 2);
        $d = (int) substr($value, 8, 2);
        return checkdate($m, $d, $y);
    }

    private function toIsoZ(string $dbUtc): string
    {
        $dt = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $dbUtc,
            new DateTimeZone('UTC')
        );
        if ($dt === false) {
            $dt = new DateTimeImmutable($dbUtc, new DateTimeZone('UTC'));
        }
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    private function normalizeUpdatedAt(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value) === 1) {
            return $value;
        }
        try {
            $dt = new DateTimeImmutable($value);
            return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            throw new ValidationException('Невалидна стойност.', 'updatedAt');
        }
    }
}
