<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /**
     * @var list<array{
     *   method: string,
     *   pattern: string,
     *   regex: string,
     *   paramNames: list<string>,
     *   handler: callable|array,
     *   middleware: list<string>
     * }>
     */
    private array $routes = [];

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function get(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('GET', $pattern, $handler, $middleware);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function post(string $pattern, callable|array $handler, array $middleware = []): void
    {
        $this->add('POST', $pattern, $handler, $middleware);
    }

    /**
     * @return array{handler: callable|array, params: array<string, string>, middleware: list<string>}
     */
    public function match(Request $r): array
    {
        $path = $r->path();
        $method = $r->method();
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        /** @var list<string> $allowed */
        $allowed = [];
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                if (!in_array($route['method'], $allowed, true)) {
                    $allowed[] = $route['method'];
                }
                continue;
            }

            /** @var array<string, string> $params */
            $params = [];
            foreach ($route['paramNames'] as $name) {
                $params[$name] = (string) ($matches[$name] ?? '');
            }

            return [
                'handler' => $route['handler'],
                'params' => $params,
                'middleware' => $route['middleware'],
            ];
        }

        if ($pathMatched) {
            throw new MethodNotAllowedException($allowed);
        }

        throw new NotFoundException();
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    private function add(string $method, string $pattern, callable|array $handler, array $middleware): void
    {
        [$regex, $paramNames] = self::compile($pattern);
        /** @var list<string> $middlewareList */
        $middlewareList = array_values(array_map('strval', $middleware));
        $this->routes[] = [
            'method' => $method,
            'pattern' => $pattern,
            'regex' => $regex,
            'paramNames' => $paramNames,
            'handler' => $handler,
            'middleware' => $middlewareList,
        ];
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private static function compile(string $pattern): array
    {
        $paramNames = [];
        $parts = preg_split(
            '/(\{[a-zA-Z_][a-zA-Z0-9_]*(?::[^}]+)?\})/',
            $pattern,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        if ($parts === false) {
            throw new \RuntimeException('Failed to compile route pattern: ' . $pattern);
        }

        $regex = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^}]+))?\}$/', $part, $m) === 1) {
                $paramNames[] = $m[1];
                $inner = $m[2] ?? '[^/]+';
                $regex .= '(?P<' . $m[1] . '>' . $inner . ')';
                continue;
            }
            $regex .= preg_quote($part, '#');
        }

        return ['#^' . $regex . '$#u', $paramNames];
    }
}
