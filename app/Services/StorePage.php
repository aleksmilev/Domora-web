<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Response;
use App\Core\View;
use App\Models\CatalogRepository;

final class StorePage
{
    public function __construct(
        private View $view,
        private Content $content,
        private CatalogRepository $catalog,
        private Clock $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array{
     *   title?: string,
     *   description?: string,
     *   pageId?: string,
     *   navActive?: ?string,
     *   navCurrent?: bool,
     *   canonical?: ?string,
     *   robots?: ?string,
     *   status?: int
     * } $meta
     */
    public function render(string $template, array $data = [], array $meta = []): Response
    {
        $snapshot = $this->catalog->activeSnapshot();
        $navCategories = array_slice(array_values($snapshot->categories()), 0, 6);

        $navActive = $meta['navActive'] ?? null;
        $navCurrent = array_key_exists('navCurrent', $meta) ? (bool) $meta['navCurrent'] : true;
        $navKeys = ['home', 'all', 'offers'];
        foreach ($navCategories as $category) {
            $navKeys[] = (string) $category['slug'];
        }
        if ($navActive !== null && !in_array($navActive, $navKeys, true)) {
            $navActive = 'all';
            $navCurrent = false;
        }

        $brand = $this->brandDisplayName();
        $pageId = (string) ($meta['pageId'] ?? '');
        if ($pageId === 'pg-home') {
            $documentTitle = $brand . ' – мебели и матраци';
        } else {
            $title = (string) ($meta['title'] ?? '');
            $documentTitle = $title !== '' ? ($title . ' – ' . $brand) : $brand;
        }

        $data['snapshot'] = $snapshot;
        $data['navCategories'] = $navCategories;
        $data['navActive'] = $navActive;
        $data['navCurrent'] = $navCurrent;
        $data['pageId'] = $pageId !== '' ? $pageId : 'pg-store';
        $data['documentTitle'] = $documentTitle;
        $data['metaDescription'] = (string) ($meta['description'] ?? '');
        $data['canonical'] = $meta['canonical'] ?? null;
        $data['robots'] = $meta['robots'] ?? null;
        $data['sofiaYear'] = (int) $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Sofia'))->format('Y');

        $html = $this->view->render($template, $data, 'layouts/store');
        $status = (int) ($meta['status'] ?? 200);
        return Response::html($html, $status);
    }

    private function brandDisplayName(): string
    {
        $raw = $this->content->get('shared.brandName');
        if ($raw === '') {
            return '';
        }
        $first = mb_strtoupper(mb_substr($raw, 0, 1, 'UTF-8'), 'UTF-8');
        $rest = mb_strtolower(mb_substr($raw, 1, null, 'UTF-8'), 'UTF-8');
        return $first . $rest;
    }
}
