<?php
declare(strict_types=1);

namespace App\Core;

final class Config
{
    private static ?self $instance = null;

    /** @param array<string, mixed> $data */
    private function __construct(private array $data)
    {
    }

    public static function load(string $root): self
    {
        $defaults = require $root . '/config/config.php';
        if (!is_array($defaults)) {
            throw new \RuntimeException('config/config.php must return an array.');
        }

        $localPath = $root . '/config/config.local.php';
        if (is_file($localPath)) {
            $local = require $localPath;
            if (!is_array($local)) {
                throw new \RuntimeException('config/config.local.php must return an array.');
            }
            $defaults = array_replace_recursive($defaults, $local);
        }

        self::$instance = new self($defaults);
        return self::$instance;
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            throw new \RuntimeException('Config has not been loaded.');
        }
        return self::$instance;
    }

    public function get(string $dotKey, mixed $default = null): mixed
    {
        $parts = explode('.', $dotKey);
        $value = $this->data;
        foreach ($parts as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->data;
    }

    public function set(string $dotKey, mixed $value): void
    {
        $parts = explode('.', $dotKey);
        $ref = &$this->data;
        foreach ($parts as $i => $part) {
            if ($i === count($parts) - 1) {
                $ref[$part] = $value;
                return;
            }
            if (!isset($ref[$part]) || !is_array($ref[$part])) {
                $ref[$part] = [];
            }
            $ref = &$ref[$part];
        }
    }
}
