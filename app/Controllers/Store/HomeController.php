<?php
declare(strict_types=1);

namespace App\Controllers\Store;

use App\Core\Clock;
use App\Core\Request;
use App\Core\Response;
use App\Models\CatalogRepository;
use App\Models\SettingsRepository;
use App\Services\CatalogSnapshot;
use App\Services\Listing;
use App\Services\Offer;
use App\Services\StorePage;

final class HomeController
{
    private const DEFAULT_SECTIONS = [
        'hero', 'services', 'categories', 'offers', 'guides', 'popular', 'stores',
    ];

    public function __construct(
        private StorePage $storePage,
        private CatalogRepository $catalog,
        private SettingsRepository $settings,
        private Clock $clock,
    ) {
    }

    public function index(Request $request): Response
    {
        $snapshot = $this->catalog->activeSnapshot();
        $listing = new Listing($snapshot, $this->clock->todaySofia());

        /** @var list<string> $sections */
        $sections = $this->settings->get('home.sections', self::DEFAULT_SECTIONS);
        if (!is_array($sections) || $sections === []) {
            $sections = self::DEFAULT_SECTIONS;
        }
        /** @var list<string> $hidden */
        $hidden = $this->settings->get('home.hidden', []);
        if (!is_array($hidden)) {
            $hidden = [];
        }
        $hiddenSet = array_fill_keys(array_map('strval', $hidden), true);

        $visible = [];
        foreach ($sections as $section) {
            $section = (string) $section;
            if (isset($hiddenSet[$section])) {
                continue;
            }
            if (!in_array($section, self::DEFAULT_SECTIONS, true)) {
                continue;
            }
            $visible[] = $section;
        }

        $navCategories = array_slice(array_values($snapshot->categories()), 0, 6);

        return $this->storePage->render('store/home', [
            'sections' => $visible,
            'navCategoryTiles' => $navCategories,
            'featuredCards' => $this->productCards(
                $snapshot,
                $listing,
                $this->settings->get('home.featured', []),
                true
            ),
            'popularCards' => $this->productCards(
                $snapshot,
                $listing,
                $this->settings->get('home.popular', []),
                false
            ),
            'promoDateLabel' => $this->promoDateLabel(),
            'mattressesPath' => ($mattresses = $snapshot->categoryBySlug('mattresses')) !== null
                ? category_path($mattresses)
                : '/categories',
            'bannerTargets' => [
                0 => ($bedrooms = $snapshot->categoryBySlug('bedrooms')) !== null
                    ? url(category_path($bedrooms))
                    : url('/categories'),
                1 => ($sofas = $snapshot->categoryBySlug('sofas')) !== null
                    ? url(category_path($sofas))
                    : url('/categories'),
            ],
        ], [
            'title' => '',
            'description' => 'Разгледайте матраци, мебели за спалня, дневна и трапезария. Категории, продуктови размери, предложения и информация за магазините.',
            'pageId' => 'pg-home',
            'navActive' => 'home',
            'navCurrent' => true,
            'canonicalPath' => '/',
            'organization' => true,
        ]);
    }

    /**
     * @param list<mixed> $ids
     * @return list<array{product: array<string, mixed>, offer: Offer}>
     */
    private function productCards(
        CatalogSnapshot $snapshot,
        Listing $listing,
        mixed $ids,
        bool $useDefaultSize,
    ): array {
        if (!is_array($ids)) {
            return [];
        }
        $out = [];
        foreach ($ids as $id) {
            $product = $snapshot->product((int) $id);
            if ($product === null) {
                continue;
            }
            $fixed = null;
            if ($useDefaultSize) {
                $default = $product['defaultSize'] ?? null;
                if (is_string($default) && $default !== '') {
                    $fixed = $default;
                }
            }
            $offer = $listing->offerFor($product, fixedSize: $fixed);
            if ($offer === null) {
                continue;
            }
            $out[] = ['product' => $product, 'offer' => $offer];
        }
        return $out;
    }

    private function promoDateLabel(): string
    {
        $raw = t_raw('home.promo.date');
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $raw);
        if ($dt === false) {
            return 'до ' . $raw;
        }
        return 'до ' . $dt->format('d.m.Y');
    }
}
