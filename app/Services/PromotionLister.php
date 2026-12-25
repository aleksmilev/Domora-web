<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;

final class PromotionLister
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    /**
     * @return list<array{
     *   product: array{id: int, name: string, code: string, image: ?array<string, mixed>, url: string},
     *   hasVariants: bool,
     *   rules: list<array<string, mixed>>
     * }>
     */
    public function list(string $status, string $q): array
    {
        if (!in_array($status, ['all', 'active', 'scheduled', 'expired', 'none'], true)) {
            $status = 'all';
        }
        $today = $this->clock->todaySofia();
        $q = trim($q);

        $sql = 'SELECT p.id, p.public_id, p.slug, p.name, p.code,
                       i.path, i.thumb_path, i.width, i.height, i.thumb_width, i.thumb_height,
                       i.is_cutout, i.id AS image_row_id
                FROM products p
                LEFT JOIN product_images pi ON pi.product_id = p.id AND pi.role = \'main\'
                LEFT JOIN images i ON i.id = pi.image_id
                WHERE p.archived_at IS NULL';
        $params = [];
        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            $sql .= ' AND (p.name LIKE :q ESCAPE :esc OR p.code LIKE :q2 ESCAPE :esc2)';
            $params['q'] = '%' . $escaped . '%';
            $params['q2'] = '%' . $escaped . '%';
            $params['esc'] = '\\';
            $params['esc2'] = '\\';
        }
        $sql .= ' ORDER BY p.sort_order ASC, p.id ASC';
        $products = $this->db->all($sql, $params);
        if ($products === []) {
            return [];
        }

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $products);
        [$in, $inParams] = $this->db->inList('pid', $ids);
        $variantRows = $this->db->all(
            'SELECT * FROM product_variants
             WHERE product_id IN ' . $in . '
             ORDER BY CASE WHEN size IS NULL THEN 0 ELSE 1 END ASC,
                      sort_order ASC, id ASC',
            $inParams
        );
        /** @var array<int, list<array<string, mixed>>> $byProduct */
        $byProduct = [];
        foreach ($variantRows as $row) {
            $byProduct[(int) $row['product_id']][] = $row;
        }

        $out = [];
        foreach ($products as $product) {
            $pid = (int) $product['id'];
            $variants = $byProduct[$pid] ?? [];
            $sized = [];
            $base = null;
            foreach ($variants as $v) {
                if ($v['size'] === null || $v['size'] === '') {
                    $base = $v;
                } else {
                    $sized[] = $v;
                }
            }
            $hasVariants = $sized !== [];
            $source = $hasVariants ? $sized : ($base !== null ? [$base] : []);
            $rules = [];
            foreach ($source as $row) {
                $rule = PriceRule::fromVariantRow($row);
                $st = Pricing::status($rule, $today);
                if ($status !== 'all' && $st !== $status) {
                    continue;
                }
                $rules[] = [
                    'size' => $hasVariants ? (string) $row['size'] : null,
                    'status' => $st,
                    'kind' => $rule->kind,
                    'value' => $rule->value,
                    'start' => $rule->start,
                    'end' => $rule->end,
                ];
            }
            if ($rules === []) {
                continue;
            }

            $image = null;
            if (($product['path'] ?? null) !== null && $product['path'] !== '') {
                $image = [
                    'id' => (int) ($product['image_row_id'] ?? 0),
                    'url' => upload_url((string) $product['path']),
                    'thumbUrl' => upload_url((string) $product['thumb_path']),
                    'width' => (int) $product['width'],
                    'height' => (int) $product['height'],
                    'thumbWidth' => (int) $product['thumb_width'],
                    'thumbHeight' => (int) $product['thumb_height'],
                    'isCutout' => (bool) $product['is_cutout'],
                ];
            }

            $out[] = [
                'product' => [
                    'id' => $pid,
                    'name' => (string) $product['name'],
                    'code' => (string) $product['code'],
                    'image' => $image,
                    'url' => '/product/' . (int) $product['public_id'],
                ],
                'hasVariants' => $hasVariants,
                'rules' => $rules,
            ];
        }

        return $out;
    }
}
