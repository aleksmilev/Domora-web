<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Builds canonical URLs, Open Graph tags and schema.org JSON-LD for public pages.
 * Pure over its inputs: the base URL comes from config('app_url') (decision D5).
 */
final class Seo
{
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    private string $appUrl;

    public function __construct(private Content $content, string $appUrl)
    {
        $this->appUrl = rtrim($appUrl, '/');
    }

    /** Safe to print inside <script type="application/ld+json"> or application/json. */
    public static function encode(array $data): string
    {
        $json = json_encode($data, self::JSON_FLAGS);
        return $json === false ? '{}' : $json;
    }

    /** Absolute URL for a site path. */
    public function absolute(string $path): string
    {
        return $this->appUrl . ($path === '' ? '/' : $path);
    }

    /**
     * Absolute canonical URL. Only the parameters listed in $keepQuery are kept
     * (name => value); everything else (filters, sort, size) is dropped.
     *
     * @param array<string, string> $keepQuery
     */
    public function canonical(string $path, array $keepQuery = []): string
    {
        $url = $this->absolute($path);
        $keep = array_filter($keepQuery, static fn ($v): bool => $v !== '');
        if ($keep !== []) {
            $url .= '?' . http_build_query($keep, '', '&', PHP_QUERY_RFC3986);
        }
        return $url;
    }

    /**
     * Absolute URL of the large file of an image array, or null.
     *
     * @param array<string, mixed>|null $image
     */
    public function imageUrl(?array $image): ?string
    {
        $path = is_array($image) ? ($image['path'] ?? null) : null;
        if (!is_string($path) || $path === '') {
            return null;
        }
        return $this->absolute('/uploads/' . ltrim($path, '/'));
    }

    /**
     * @param array{title?: string, description?: string, url?: ?string, image?: ?string, type?: string, siteName?: string} $meta
     * @return array<string, string> property/name => content, in print order
     */
    public function openGraph(array $meta): array
    {
        $tags = ['og:type' => (string) ($meta['type'] ?? 'website')];
        if (($meta['title'] ?? '') !== '') {
            $tags['og:title'] = (string) $meta['title'];
        }
        if (($meta['description'] ?? '') !== '') {
            $tags['og:description'] = (string) $meta['description'];
        }
        if (($meta['url'] ?? null) !== null && $meta['url'] !== '') {
            $tags['og:url'] = (string) $meta['url'];
        }
        if (($meta['image'] ?? null) !== null && $meta['image'] !== '') {
            $tags['og:image'] = (string) $meta['image'];
        }
        $tags['og:locale'] = 'bg_BG';
        if (($meta['siteName'] ?? '') !== '') {
            $tags['og:site_name'] = (string) $meta['siteName'];
        }
        $tags['twitter:card'] = 'summary_large_image';
        return $tags;
    }

    /** @return array<string, mixed> */
    public function organization(): array
    {
        $shop = $this->content->get('shared.shop');
        $locality = '';
        $comma = mb_strpos($shop, ',', 0, 'UTF-8');
        if ($comma !== false) {
            $locality = trim(mb_substr($shop, $comma + 1, null, 'UTF-8'));
        }

        $address = [
            '@type' => 'PostalAddress',
            'streetAddress' => $this->content->get('shared.address'),
        ];
        if ($locality !== '') {
            $address['addressLocality'] = $locality;
        }
        $address['addressCountry'] = 'BG';

        $org = [
            '@context' => 'https://schema.org',
            '@type' => 'FurnitureStore',
            'name' => $this->content->get('shared.brandName') !== ''
                ? self::brandCase($this->content->get('shared.brandName'))
                : '',
            'url' => $this->absolute('/'),
            'telephone' => $this->content->get('shared.phone'),
            'email' => $this->content->get('shared.email'),
            'address' => $address,
        ];
        $image = $this->imageUrl($this->content->image('shared.showroom'));
        if ($image !== null) {
            $org['image'] = $image;
        }
        $hours = $this->content->get('shared.hours');
        if ($hours !== '') {
            $org['description'] = 'Работно време: ' . $hours;
        }
        return $org;
    }

    /**
     * @param array{
     *   product: array<string, mixed>,
     *   variantsJson: list<array<string, mixed>>,
     *   gallery: list<array<string, mixed>>,
     *   stockText?: string
     * } $productView
     * @return array<string, mixed>
     */
    public function product(array $productView, ?string $categoryName = null): array
    {
        $product = $productView['product'];
        $url = $this->absolute(product_path($product));

        $images = [];
        foreach ($productView['gallery'] as $image) {
            $u = $this->imageUrl($image);
            if ($u !== null) {
                $images[] = $u;
            }
        }
        if ($images === [] && is_array($product['image'] ?? null)) {
            $u = $this->imageUrl($product['image']);
            if ($u !== null) {
                $images[] = $u;
            }
        }

        $variants = $productView['variantsJson'];
        $prices = array_map(static fn (array $v): int => (int) $v['priceCents'], $variants);
        $madeToOrder = $variants !== [] && array_reduce(
            $variants,
            static fn (bool $all, array $v): bool => $all && ($v['madeToOrder'] ?? false) === true,
            true
        );
        $availability = $madeToOrder ? 'https://schema.org/MadeToOrder' : 'https://schema.org/InStock';

        $sized = count($variants) > 0 && $variants[0]['size'] !== null;
        if ($sized) {
            $offers = [
                '@type' => 'AggregateOffer',
                'priceCurrency' => 'EUR',
                'lowPrice' => self::decimal(min($prices)),
                'highPrice' => self::decimal(max($prices)),
                'offerCount' => count($variants),
                'url' => $url,
            ];
        } else {
            $offers = [
                '@type' => 'Offer',
                'price' => self::decimal($prices[0] ?? 0),
                'priceCurrency' => 'EUR',
                'url' => $url,
            ];
        }
        $offers['availability'] = $availability;
        $offers['itemCondition'] = 'https://schema.org/NewCondition';

        $ld = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) $product['name'],
            'sku' => (string) $product['code'],
            'description' => (string) ($product['description'] ?? ''),
            'url' => $url,
        ];
        if ($images !== []) {
            $ld['image'] = $images;
        }
        if ($categoryName !== null && $categoryName !== '') {
            $ld['category'] = $categoryName;
        }
        // No priced variant yet: no offer, so search engines are not told it costs 0.
        if ($variants !== []) {
            $ld['offers'] = $offers;
        }
        return $ld;
    }

    /**
     * @param list<array{name: string, url: ?string}> $items last item may have no URL (current page)
     * @return array<string, mixed>
     */
    public function breadcrumbs(array $items): array
    {
        $list = [];
        foreach (array_values($items) as $i => $item) {
            $entry = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $item['name']];
            if (($item['url'] ?? null) !== null && $item['url'] !== '') {
                $entry['item'] = $item['url'];
            }
            $list[] = $entry;
        }
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $list,
        ];
    }

    private static function decimal(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    private static function brandCase(string $raw): string
    {
        return mb_strtoupper(mb_substr($raw, 0, 1, 'UTF-8'), 'UTF-8')
            . mb_strtolower(mb_substr($raw, 1, null, 'UTF-8'), 'UTF-8');
    }
}
