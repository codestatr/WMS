<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Application container / service locator.
 *
 * Binds singletons and factory closures, resolves them on demand.
 * Thin by design — no heavy DI framework needed.
 */
class Application
{
    private static ?Application $instance = null;

    /** @var array<string, callable|object> */
    private array $bindings  = [];
    /** @var array<string, object> */
    private array $instances = [];

    public string $basePath;

    public function __construct(string $basePath)
    {
        $this->basePath       = rtrim($basePath, '/\\');
        self::$instance       = $this;

        $this->instance(self::class, $this);
        $this->instance(static::class, $this);

        $this->registerCoreBindings();
    }

    public static function getInstance(): static
    {
        if (self::$instance === null) {
            self::$instance = new self(dirname(__DIR__, 2));
        }

        return self::$instance;
    }

    // ── Binding ──────────────────────────────────────────────────────────────

    /** Register a factory; called fresh each resolve. */
    public function bind(string $abstract, callable $factory): void
    {
        $this->bindings[$abstract] = $factory;
    }

    /** Register a singleton factory; resolved once. */
    public function singleton(string $abstract, callable $factory): void
    {
        $this->bindings[$abstract] = function () use ($abstract, $factory) {
            if (!isset($this->instances[$abstract])) {
                $this->instances[$abstract] = $factory($this);
            }
            return $this->instances[$abstract];
        };
    }

    /** Register a pre-built instance. */
    public function instance(string $abstract, object $obj): void
    {
        $this->instances[$abstract] = $obj;
        $this->bindings[$abstract]  = fn() => $obj;
    }

    /** Resolve a binding or auto-wire a class. */
    public function make(string $abstract): mixed
    {
        // Singleton instances
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        // Registered factory bindings
        if (isset($this->bindings[$abstract])) {
            $instance = ($this->bindings[$abstract])($this);
            $this->instances[$abstract] = $instance;
            return $instance;
        }

        // Auto-wire via reflection
        if (class_exists($abstract)) {
            $ref         = new \ReflectionClass($abstract);
            $constructor = $ref->getConstructor();

            if (!$constructor || $constructor->getNumberOfParameters() === 0) {
                return new $abstract();
            }

            // Resolve each constructor parameter recursively
            $args = [];
            foreach ($constructor->getParameters() as $param) {
                $type = $param->getType();

                // Named type (class or interface)
                if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                    $args[] = $this->make($type->getName());
                } elseif ($param->isDefaultValueAvailable()) {
                    $args[] = $param->getDefaultValue();
                } else {
                    throw new \RuntimeException(
                        "Cannot auto-wire [{$abstract}]: parameter \${$param->getName()} has no resolvable type."
                    );
                }
            }

            return $ref->newInstanceArgs($args);
        }

        throw new \RuntimeException("No binding registered for [{$abstract}].");
    }

    // ── Convenience ──────────────────────────────────────────────────────────

    public function path(string $relative = ''): string
    {
        return $this->basePath . ($relative ? DIRECTORY_SEPARATOR . ltrim($relative, '/\\') : '');
    }

    public function configPath(string $file = ''): string
    {
        return $this->path('config' . ($file ? '/' . $file : ''));
    }

    public function storagePath(string $relative = ''): string
    {
        return $this->path('storage' . ($relative ? '/' . $relative : ''));
    }

    // ── Config helper (cached) ────────────────────────────────────────────────

    private array $configs = [];

    public function config(string $key, mixed $default = null): mixed
    {
        [$file, $dotKey] = array_pad(explode('.', $key, 2), 2, null);

        if (!isset($this->configs[$file])) {
            $path = $this->configPath("{$file}.php");
            $this->configs[$file] = file_exists($path) ? require $path : [];
        }

        if ($dotKey === null) {
            return $this->configs[$file];
        }

        return $this->dotGet($this->configs[$file], $dotKey, $default);
    }

    private function dotGet(array $array, string $key, mixed $default): mixed
    {
        foreach (explode('.', $key) as $segment) {
            if (!is_array($array) || !array_key_exists($segment, $array)) {
                return $default;
            }
            $array = $array[$segment];
        }
        return $array;
    }

    // ── Core bindings ─────────────────────────────────────────────────────────

    private function registerCoreBindings(): void
    {
        $app = $this;

        $this->singleton(Database::class, fn() => new Database(
            $app->config('database.connections.mysql')
        ));

        $this->singleton(Logger::class, fn() => new Logger(
            $app->storagePath('logs/app.log'),
            $app->config('app.debug', false)
        ));

        $this->singleton(EventDispatcher::class, fn() => new EventDispatcher());

        $this->singleton(\App\Services\FeatureFlags::class, fn() => new \App\Services\FeatureFlags(
            $app->make(Database::class)
        ));

        $this->singleton(\App\Services\SecretsService::class, fn() => new \App\Services\SecretsService(
            $app->make(Database::class),
            env('SECRETS_KEY', str_repeat('0', 64))
        ));

        // ── Service layer singletons (used by controllers via auto-wiring) ────
        $this->singleton(\App\Services\UserService::class, fn() => new \App\Services\UserService(
            $app->make(Database::class)
        ));

        $this->singleton(\App\Services\InvoiceService::class, fn() => new \App\Services\InvoiceService(
            $app->make(Database::class)
        ));

        $this->singleton(\App\Services\PaymentService::class, fn() => new \App\Services\PaymentService(
            $app->make(Database::class)
        ));

        $this->singleton(\App\Services\WalletLedger::class, fn() => new \App\Services\WalletLedger(
            $app->make(Database::class)
        ));

        $this->singleton(\App\Services\NotificationService::class, fn() => new \App\Services\NotificationService(
            $app->make(Database::class)
        ));

        $this->singleton(\App\Services\ScheduleService::class, fn() => new \App\Services\ScheduleService(
            $app->make(Database::class)
        ));
    }
}
