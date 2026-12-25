<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\CatalogRepository;

final class StorePage
{
    public function __construct(
        private View $view,
        private Content $content,
        private CatalogRepository $catalog,
        private Clock $clock,
        private Seo $seo,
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
     *   canonicalPath?: ?string,
     *   canonicalQuery?: array<string, string>,
     *   ogType?: string,
     *   ogImage?: ?array<string, mixed>,
     *   organization?: bool,
     *   jsonLd?: list<array<string, mixed>>,
     *   robots?: ?string,
     *   status?: int,
     *   adminTemplate?: string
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

        $editMode = is_edit_mode();
        $adminTemplate = $this->resolveAdminTemplate($template, $data, $meta);
        if ($editMode) {
            $documentTitle = 'Админ · ' . $documentTitle;
        }

        $data['snapshot'] = $snapshot;
        $data['navCategories'] = $navCategories;
        $data['navActive'] = $navActive;
        $data['navCurrent'] = $navCurrent;
        $data['pageId'] = $pageId !== '' ? $pageId : 'pg-store';
        $data['documentTitle'] = $documentTitle;
        $data['metaDescription'] = (string) ($meta['description'] ?? '');
        $canonical = null;
        $jsonLd = [];
        $ogTags = [];
        if (!$editMode) {
            $canonicalPath = $meta['canonicalPath'] ?? null;
            if (is_string($canonicalPath)) {
                $canonical = $this->seo->canonical($canonicalPath, $meta['canonicalQuery'] ?? []);
            }
            $ogImage = $meta['ogImage'] ?? null;
            $ogTags = $this->seo->openGraph([
                'type' => (string) ($meta['ogType'] ?? 'website'),
                'title' => $documentTitle,
                'description' => (string) ($meta['description'] ?? ''),
                'url' => $canonical,
                'image' => $this->seo->imageUrl(is_array($ogImage) ? $ogImage : $this->content->image('home.hero')),
                'siteName' => $brand,
            ]);
            if (($meta['organization'] ?? false) === true) {
                $jsonLd[] = $this->seo->organization();
            }
            foreach ($meta['jsonLd'] ?? [] as $block) {
                $jsonLd[] = $block;
            }
        }
        $data['canonical'] = $canonical;
        $data['ogTags'] = $ogTags;
        $data['jsonLd'] = $jsonLd;
        // Staging and local copies must never be indexed (stage 12).
        $data['robots'] = config('env') === 'production' ? ($meta['robots'] ?? null) : 'noindex,nofollow';
        $data['sofiaYear'] = (int) $this->clock->now()->setTimezone(new \DateTimeZone('Europe/Sofia'))->format('Y');
        $data['editMode'] = $editMode;
        $data['adminTemplate'] = $adminTemplate;

        // A signed-in admin browsing the public site gets a slim bar (never cached, never for guests).
        $adminViewer = false;
        if (!$editMode) {
            try {
                $adminViewer = $this->isAdminViewer();
            } catch (\Throwable) {
                // A cosmetic bar must never take a public page down.
                $adminViewer = false;
            }
        }
        $data['adminViewer'] = $adminViewer;
        $data['adminPanelUrl'] = $adminViewer ? $this->adminPanelUrl() : '/admin/';

        $html = $this->view->render($template, $data, 'layouts/store');
        $status = (int) ($meta['status'] ?? 200);
        $response = Response::html($html, $status);
        if ($adminViewer) {
            $response = $response->withHeader('Cache-Control', 'private, no-store');
        }
        return $response;
    }

    /**
     * True when the visitor holds a live admin session. The session is only touched when the
     * session cookie is present (or under test, where sessions live in memory), so anonymous
     * traffic stays session-free and cacheable.
     */
    private function isAdminViewer(): bool
    {
        $request = Request::current();
        if ($request === null || !Kernel::hasInstance()) {
            return false;
        }
        $hasCookie = $request->cookie((string) config('session.name', 'domora_admin')) !== null;
        if (!$hasCookie && (string) config('env') !== 'test') {
            return false;
        }
        $container = Kernel::instance()->container();
        if (!$container->has(Auth::class) || !$container->has(Session::class)) {
            return false;
        }
        /** @var Session $session */
        $session = $container->get(Session::class);
        $session->start();
        /** @var Auth $auth */
        $auth = $container->get(Auth::class);
        return $auth->user() !== null;
    }

    /** The same page inside the admin editor, or the admin home where no twin exists. */
    private function adminPanelUrl(): string
    {
        $request = Request::current();
        if ($request === null) {
            return '/admin/';
        }
        $path = $request->path();
        if ($path === '/order' || str_starts_with($path, '/order/')) {
            return '/admin/';
        }
        /** @var array<string, mixed> $query */
        $query = $request->queryAll();
        return url('/admin' . ($path === '/' ? '/' : $path), $query);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $meta
     */
    private function resolveAdminTemplate(string $template, array $data, array $meta): string
    {
        if (isset($meta['adminTemplate']) && is_string($meta['adminTemplate']) && $meta['adminTemplate'] !== '') {
            return $meta['adminTemplate'];
        }

        return match ($template) {
            'store/home' => 'index',
            'store/categories' => 'categories',
            'store/listing' => 'category',
            'store/product', 'store/product-missing' => 'product',
            'store/404' => '404',
            'store/pages/stores' => 'stores',
            'store/pages/info' => (string) ($data['current'] ?? 'about'),
            'store/order' => 'index',
            default => 'index',
        };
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
