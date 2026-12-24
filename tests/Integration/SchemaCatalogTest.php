<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Testing\DatabaseTestCase;
use PDOException;

final class SchemaCatalogTest extends DatabaseTestCase
{
    public function testCodeIsCaseInsensitiveUnique(): void
    {
        $now = '2026-12-24 10:00:00';
        $this->insertProduct('prod-a', 'DM-X', $now);

        $e = $this->assertThrows(PDOException::class, function () use ($now): void {
            $this->insertProduct('prod-b', 'dm-x', $now);
        });
        $this->assertSame('23000', $e->getCode());
    }

    public function testDeletingProductCascades(): void
    {
        $now = '2026-12-24 10:00:00';
        $catId = $this->insertCategory('mattresses', 'Матраци', $now);
        $productId = $this->insertProduct('pocket', 'DM-MAT-024', $now, $catId);

        $this->db()->run(
            'INSERT INTO product_categories (product_id, category_id) VALUES (:p, :c)',
            ['p' => $productId, 'c' => $catId]
        );
        $this->db()->run(
            'INSERT INTO product_variants (product_id, size, regular_price_cents, made_to_order, sort_order)
             VALUES (:p, NULL, 10000, 0, 0)',
            ['p' => $productId]
        );
        $this->db()->run(
            'INSERT INTO product_specs (product_id, label, value, sort_order) VALUES (:p, :l, :v, 0)',
            ['p' => $productId, 'l' => 'Височина', 'v' => '20 см']
        );

        $this->db()->run('DELETE FROM products WHERE id = :id', ['id' => $productId]);

        $this->assertSame(0, (int) $this->db()->scalar(
            'SELECT COUNT(*) FROM product_variants WHERE product_id = :id',
            ['id' => $productId]
        ));
        $this->assertSame(0, (int) $this->db()->scalar(
            'SELECT COUNT(*) FROM product_specs WHERE product_id = :id',
            ['id' => $productId]
        ));
        $this->assertSame(0, (int) $this->db()->scalar(
            'SELECT COUNT(*) FROM product_categories WHERE product_id = :id',
            ['id' => $productId]
        ));
    }

    public function testImageInUseCannotBeDeleted(): void
    {
        $now = '2026-12-24 10:00:00';
        $imageId = $this->insertImage('a1/test.webp', $now);
        $productId = $this->insertProduct('with-img', 'DM-IMG-1', $now);
        $this->db()->run(
            'INSERT INTO product_images (product_id, image_id, role, alt, sort_order)
             VALUES (:p, :i, \'main\', \'\', 0)',
            ['p' => $productId, 'i' => $imageId]
        );

        $this->assertThrows(PDOException::class, function () use ($imageId): void {
            $this->db()->run('DELETE FROM images WHERE id = :id', ['id' => $imageId]);
        });
    }

    public function testCyrillicSlugCollationDoesNotFoldLatin(): void
    {
        $now = '2026-12-24 10:00:00';
        $this->insertCategory('beds', 'Легла', $now);

        $this->assertThrows(PDOException::class, function () use ($now): void {
            $this->insertCategory('Beds', 'Beds', $now);
        });
    }

    private function insertImage(string $path, string $now): int
    {
        return $this->db()->insert(
            'INSERT INTO images (path, thumb_path, width, height, thumb_width, thumb_height, bytes, mime, is_cutout, created_at)
             VALUES (:path, :thumb, 800, 600, 480, 360, 1000, \'image/webp\', 0, :at)',
            ['path' => $path, 'thumb' => $path, 'at' => $now]
        );
    }

    private function insertCategory(string $slug, string $name, string $now): int
    {
        return $this->db()->insert(
            'INSERT INTO categories (slug, name, created_at, updated_at) VALUES (:slug, :name, :c, :u)',
            ['slug' => $slug, 'name' => $name, 'c' => $now, 'u' => $now]
        );
    }

    private function insertProduct(string $slug, string $code, string $now, ?int $primaryCategoryId = null): int
    {
        return $this->db()->insert(
            'INSERT INTO products (slug, code, name, description, primary_category_id, search_text, created_at, updated_at)
             VALUES (:slug, :code, :name, :desc, :cat, \'\', :c, :u)',
            [
                'slug' => $slug,
                'code' => $code,
                'name' => $slug,
                'desc' => 'desc',
                'cat' => $primaryCategoryId,
                'c' => $now,
                'u' => $now,
            ]
        );
    }
}
