<?php
declare(strict_types=1);

namespace App\Core;

final class Container
{
    /** @var array<string, callable(self): mixed> */
    private array $factories = [];

    /** @var array<string, mixed> */
    private array $instances = [];

    /** @param callable(self): mixed $factory */
    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (!isset($this->factories[$id])) {
            throw new \RuntimeException("Container has no service: {$id}");
        }
        $this->instances[$id] = ($this->factories[$id])($this);
        return $this->instances[$id];
    }

    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || array_key_exists($id, $this->instances);
    }

    /**
     * Construct a class, resolving constructor parameters by type from the container.
     *
     * @param class-string $class
     */
    public function make(string $class): object
    {
        $ref = new \ReflectionClass($class);
        if (!$ref->isInstantiable()) {
            throw new \RuntimeException("Class {$class} is not instantiable.");
        }
        $ctor = $ref->getConstructor();
        if ($ctor === null || $ctor->getNumberOfParameters() === 0) {
            return $ref->newInstance();
        }
        $args = [];
        foreach ($ctor->getParameters() as $param) {
            $type = $param->getType();
            if (!$type instanceof \ReflectionNamedType || $type->isBuiltin()) {
                if ($param->isDefaultValueAvailable()) {
                    $args[] = $param->getDefaultValue();
                    continue;
                }
                throw new \RuntimeException(
                    "Cannot resolve parameter \${$param->getName()} for {$class}."
                );
            }
            $typeName = $type->getName();
            if ($this->has($typeName)) {
                $args[] = $this->get($typeName);
                continue;
            }
            if (class_exists($typeName)) {
                $args[] = $this->make($typeName);
                continue;
            }
            if ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
                continue;
            }
            throw new \RuntimeException(
                "Cannot resolve parameter \${$param->getName()} ({$typeName}) for {$class}."
            );
        }
        return $ref->newInstanceArgs($args);
    }
}
