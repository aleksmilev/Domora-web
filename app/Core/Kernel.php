<?php
declare(strict_types=1);

namespace App\Core;

final class Kernel
{
    private static ?self $instance = null;

    private Container $container;
    private Router $router;

    public function __construct(?Container $container = null)
    {
        $this->container = $container ?? new Container();
        $this->registerServices();
        $this->router = new Router();
        $register = require APP_ROOT . '/app/routes.php';
        if (is_callable($register)) {
            $register($this->router);
        }
        self::$instance = $this;
    }

    public static function fromGlobals(): self
    {
        return self::$instance ?? new self();
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new \RuntimeException('Kernel has not been created.');
        }
        return self::$instance;
    }

    public static function hasInstance(): bool
    {
        return self::$instance !== null;
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function send(): void
    {
        $this->handle(Request::fromGlobals())->send();
    }

    public function handle(Request $request): Response
    {
        Request::setCurrent($request);
        $requestId = bin2hex(random_bytes(4));
        /** @var Logger $logger */
        $logger = $this->container->get(Logger::class);
        $logger->setRequestId($requestId);

        try {
            /** @var PageCache $pageCache */
            $pageCache = $this->container->get(PageCache::class);
            $cached = $pageCache->get($request);
            if ($cached !== null) {
                $response = $cached;
            } else {
                try {
                    $response = $this->dispatchRequest($request);
                } catch (HttpException $e) {
                    $response = $this->httpExceptionResponse($request, $e);
                }
                $routeIsCacheable = $this->routeHasCacheFlag($request);
                try {
                    $pageCache->put($request, $response, $routeIsCacheable);
                    if ($routeIsCacheable && $pageCache->key($request) !== null) {
                        $response = $pageCache->decorateFresh($response);
                    }
                } catch (\Throwable $e) {
                    // A cache write failure (disk quota, mkdir race) must not
                    // replace a page that was rendered fine with a 500.
                    $logger->warning('page cache write failed', [
                        'class' => $e::class,
                        'message' => $e->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error($e->getMessage(), [
                'class' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            $response = $this->serverErrorResponse($request, $e);
        }

        return SecurityHeaders::apply($response, $request);
    }

    /**
     * Dispatch a request to the matched handler (and its middleware) without
     * trailing-slash redirects or page cache. Used by admin twins (stage 08).
     */
    public function dispatchInternal(Request $request): Response
    {
        Request::setCurrent($request);

        $match = $this->router->match($request);
        foreach ($match['params'] as $key => $value) {
            $request->attributes[$key] = $value;
        }

        $handler = $match['handler'];
        $middleware = array_values(array_filter(
            $match['middleware'],
            static fn (string $name): bool => $name !== 'cache'
        ));

        $runner = function (Request $req) use ($handler): Response {
            return $this->invoke($handler, $req);
        };

        foreach (array_reverse($middleware) as $name) {
            $next = $runner;
            $runner = function (Request $req) use ($name, $next): Response {
                /** @var object{handle(Request, callable): Response} $mw */
                $mw = $this->makeMiddleware($name);
                return $mw->handle($req, $next);
            };
        }

        return $runner($request);
    }

    private function routeHasCacheFlag(Request $request): bool
    {
        try {
            $match = $this->router->match($request);
            return in_array('cache', $match['middleware'], true);
        } catch (HttpException) {
            return false;
        }
    }

    private function dispatchRequest(Request $request): Response
    {
        $path = $request->path();
        if ($path !== '/' && str_ends_with($path, '/')) {
            // Collapse leading slashes ("//host") so the redirect can never leave this site,
            // and encode the path so it is a safe Location value.
            $target = '/' . ltrim(rtrim($path, '/'), '/');
            $target = implode('/', array_map('rawurlencode', explode('/', $target)));
            $query = $request->queryAll();
            if ($query !== []) {
                $target .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            }
            return Response::redirect($target, 301);
        }

        return $this->dispatchInternal($request);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    private function invoke(callable|array $handler, Request $request): Response
    {
        if (is_array($handler)) {
            [$class, $method] = $handler;
            $controller = $this->container->make($class);
            $result = $controller->{$method}($request);
        } else {
            $ref = new \ReflectionFunction($handler(...));
            $result = $ref->getNumberOfParameters() === 0 ? $handler() : $handler($request);
        }

        if (!$result instanceof Response) {
            throw new \RuntimeException('Route handler must return ' . Response::class . '.');
        }
        return $result;
    }

    /** @return object{handle(Request, callable): Response} */
    private function makeMiddleware(string $name): object
    {
        if (preg_match('/^json:(\d+)$/', $name, $m) === 1) {
            return new Middleware\JsonBody((int) $m[1]);
        }

        $class = $this->middlewareClass($name);
        return $this->container->make($class);
    }

    private function middlewareClass(string $name): string
    {
        $class = match ($name) {
            'sameOrigin' => 'SameOrigin',
            'noCache' => 'NoCache',
            'session' => 'StartSession',
            'csrf' => 'VerifyCsrf',
            'auth' => 'RequireAdmin',
            default => str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $name))),
        };
        return 'App\\Core\\Middleware\\' . $class;
    }

    private function httpExceptionResponse(Request $request, HttpException $e): Response
    {
        if (str_starts_with($request->path(), '/api/')) {
            if ($e->data !== []) {
                return Response::errorWithData(
                    $e->getMessage(),
                    $e->status,
                    $e->errorCode,
                    $e->data,
                    $e->field
                );
            }
            return Response::error($e->getMessage(), $e->status, $e->errorCode, $e->field);
        }
        if ($e->status === 404) {
            try {
                /** @var \App\Services\StorePage $storePage */
                $storePage = $this->container->get(\App\Services\StorePage::class);
                return $storePage->render('store/404', [], [
                    'title' => 'Страницата не е намерена',
                    'description' => 'Търсената страница не е намерена.',
                    'pageId' => 'pg-info',
                    'navActive' => null,
                    'navCurrent' => true,
                    'status' => 404,
                    'adminTemplate' => '404',
                ]);
            } catch (\Throwable) {
                return Response::html($this->renderView('errors/500', [
                    'message' => 'Възникна грешка. Опитайте отново.',
                    'debug' => false,
                ]), 500);
            }
        }
        return Response::html($this->renderView('errors/500', [
            'message' => $e->getMessage(),
            'debug' => false,
        ]), $e->status);
    }

    private function serverErrorResponse(Request $request, \Throwable $e): Response
    {
        $publicMessage = 'Възникна грешка. Опитайте отново.';
        if (str_starts_with($request->path(), '/api/')) {
            return Response::error($publicMessage, 500, 'server');
        }

        $debug = config('debug') === true;
        return Response::html($this->renderView('errors/500', [
            'message' => $publicMessage,
            'debug' => $debug,
            'exceptionClass' => $debug ? $e::class : '',
            'exceptionMessage' => $debug ? $e->getMessage() : '',
            'exceptionLocation' => $debug ? ($e->getFile() . ':' . $e->getLine()) : '',
        ]), 500);
    }

    /** @param array<string, mixed> $data */
    private function renderView(string $template, array $data): string
    {
        $path = APP_ROOT . '/app/Views/' . $template . '.php';
        if (!is_file($path)) {
            throw new \RuntimeException('View not found: ' . $template);
        }
        ob_start();
        (static function (string $__path, array $data): void {
            require $__path;
        })($path, $data);
        return (string) ob_get_clean();
    }

    private function registerServices(): void
    {
        $c = $this->container;

        $c->set(Config::class, static fn (): Config => Config::instance());
        $c->set(Logger::class, static function (): Logger {
            return new Logger((string) config('paths.storage') . '/logs');
        });

        // Factories for classes added in later tasks (resolved on first get()).
        $c->set('App\\Core\\Database', static function (): object {
            $class = 'App\\Core\\Database';
            return new $class(config('db'));
        });
        $c->set('App\\Core\\Clock', static function (): object {
            $class = 'App\\Core\\Clock';
            return new $class();
        });
        $c->set(Session::class, static function (): Session {
            return new Session();
        });
        $c->set(\App\Models\AuditLog::class, static function ($c): \App\Models\AuditLog {
            return new \App\Models\AuditLog(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });
        $c->set(\App\Models\AdminUserRepository::class, static function ($c): \App\Models\AdminUserRepository {
            return new \App\Models\AdminUserRepository(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });
        $c->set(Auth::class, static function ($c): Auth {
            return new Auth(
                $c->get(Session::class),
                $c->get(\App\Models\AdminUserRepository::class),
                $c->get(Clock::class),
            );
        });
        $c->set(Crypto::class, static function (): Crypto {
            return new Crypto((string) config('security.app_key'));
        });
        $c->set(\App\Services\LoginThrottle::class, static function ($c): \App\Services\LoginThrottle {
            return new \App\Services\LoginThrottle(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });
        $c->set('App\\Core\\View', static function (): object {
            $class = 'App\\Core\\View';
            return new $class(APP_ROOT . '/app/Views');
        });

        $c->set('App\\Models\\ContentRepository', static function ($c): object {
            return new \App\Models\ContentRepository(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });
        $c->set('App\\Services\\Content', static function ($c): object {
            /** @var array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} $registry */
            $registry = require APP_ROOT . '/app/Content/registry.php';
            return new \App\Services\Content(
                $c->get(\App\Models\ContentRepository::class),
                $registry
            );
        });
        $c->set(PageCache::class, static function ($c): PageCache {
            $storage = rtrim((string) config('paths.storage'), '/');
            return new PageCache(
                $storage . '/cache/pages',
                $c->get(Clock::class),
                (int) config('cache.max_files', 2000),
                (bool) config('cache.enabled', true),
            );
        });
        $c->set(\App\Services\CacheInvalidator::class, static function ($c): \App\Services\CacheInvalidator {
            return new \App\Services\FilePageCacheInvalidator($c->get(PageCache::class));
        });
        $c->set(\App\Services\ContentEditor::class, static function ($c): \App\Services\ContentEditor {
            return new \App\Services\ContentEditor(
                $c->get(\App\Services\Content::class),
                $c->get(\App\Models\ContentRepository::class),
                $c->get(\App\Models\ImageRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(Database::class),
                $c->get(\App\Services\CacheInvalidator::class),
            );
        });
        $c->set(\App\Models\ProductRepository::class, static function ($c): \App\Models\ProductRepository {
            return new \App\Models\ProductRepository(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });
        $c->set(\App\Services\ProductEditor::class, static function ($c): \App\Services\ProductEditor {
            return new \App\Services\ProductEditor(
                $c->get(Database::class),
                $c->get(\App\Models\ProductRepository::class),
                $c->get(\App\Models\CatalogRepository::class),
                $c->get(\App\Models\ImageRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(\App\Services\CacheInvalidator::class),
                $c->get(Clock::class),
            );
        });
        $c->set(\App\Models\CategoryRepository::class, static function ($c): \App\Models\CategoryRepository {
            return new \App\Models\CategoryRepository(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });
        $c->set(\App\Services\CategoryEditor::class, static function ($c): \App\Services\CategoryEditor {
            return new \App\Services\CategoryEditor(
                $c->get(Database::class),
                $c->get(\App\Models\CategoryRepository::class),
                $c->get(\App\Models\CatalogRepository::class),
                $c->get(\App\Models\ImageRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(\App\Services\CacheInvalidator::class),
                $c->get(Clock::class),
            );
        });
        $c->set('App\\Models\\CatalogRepository', static function ($c): object {
            return new \App\Models\CatalogRepository($c->get(Database::class));
        });
        $c->set(\App\Services\Seo::class, static function ($c): \App\Services\Seo {
            return new \App\Services\Seo(
                $c->get(\App\Services\Content::class),
                (string) config('app_url'),
            );
        });
        $c->set('App\\Services\\StorePage', static function ($c): object {
            return new \App\Services\StorePage(
                $c->get(View::class),
                $c->get(\App\Services\Content::class),
                $c->get(\App\Models\CatalogRepository::class),
                $c->get(Clock::class),
                $c->get(\App\Services\Seo::class),
            );
        });
        $c->set(\App\Models\SettingsRepository::class, static function ($c): \App\Models\SettingsRepository {
            return new \App\Models\SettingsRepository(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });
        $c->set(\App\Services\HomeEditor::class, static function ($c): \App\Services\HomeEditor {
            return new \App\Services\HomeEditor(
                $c->get(Database::class),
                $c->get(\App\Models\SettingsRepository::class),
                $c->get(\App\Models\AuditLog::class),
                $c->get(\App\Services\CacheInvalidator::class),
            );
        });
        $c->set(\App\Services\PromotionLister::class, static function ($c): \App\Services\PromotionLister {
            return new \App\Services\PromotionLister(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });

        $c->set(\App\Services\Images\ImageProcessor::class, static function (): \App\Services\Images\ImageProcessor {
            $storage = rtrim((string) config('paths.storage'), '/');
            $tmp = $storage . '/tmp';
            if (!is_dir($tmp) && !@mkdir($tmp, 0750, true) && !is_dir($tmp)) {
                throw new \RuntimeException('Cannot create storage/tmp');
            }
            return new \App\Services\Images\ImageProcessor(
                $tmp,
                (int) config('uploads.max_bytes', 15728640),
            );
        });
        $c->set(\App\Services\Images\ImageStore::class, static function (): \App\Services\Images\ImageStore {
            return new \App\Services\Images\ImageStore((string) config('paths.uploads'));
        });
        $c->set(\App\Models\ImageRepository::class, static function ($c): \App\Models\ImageRepository {
            return new \App\Models\ImageRepository(
                $c->get(Database::class),
                $c->get(Clock::class),
            );
        });

        $c->set(Mailer::class, static function ($c): Mailer {
            /** @var array<string, mixed> $mail */
            $mail = config('mail');
            if (!is_array($mail)) {
                $mail = [];
            }
            return new Mailer(
                $mail,
                (string) config('paths.storage'),
                $c->get(Logger::class),
            );
        });
        $c->set(\App\Services\OrderNotifier::class, static function ($c): object {
            return new \App\Services\OrderMailer(
                $c->get(Mailer::class),
                $c->get(View::class),
                $c->get(\App\Services\Content::class),
            );
        });
    }
}
