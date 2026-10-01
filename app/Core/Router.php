<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Router
 *
 * Pattern: /{locale}/admin/customers/{id}
 * Supports named parameters, optional groups, middleware stacks, route groups,
 * named routes, and redirects.
 *
 * Controller syntax:  'ControllerClass@method'
 * Closure syntax:     fn(Request $req, Response $res) => ...
 */
class Router
{
    /** @var array<array{method:string, pattern:string, handler:mixed, middleware:string[], name:string|null}> */
    private array  $routes         = [];
    private array  $namedRoutes    = [];
    private array  $groupStack     = [];   // current group middleware/prefix
    private string $currentPrefix  = '';
    private array  $currentMiddleware = [];

    // ── Registration ──────────────────────────────────────────────────────────

    public function get(string $uri, mixed $handler, array $middleware = [], ?string $name = null): static
    {
        return $this->addRoute('GET', $uri, $handler, $middleware, $name);
    }

    public function post(string $uri, mixed $handler, array $middleware = [], ?string $name = null): static
    {
        return $this->addRoute('POST', $uri, $handler, $middleware, $name);
    }

    public function put(string $uri, mixed $handler, array $middleware = [], ?string $name = null): static
    {
        return $this->addRoute('PUT', $uri, $handler, $middleware, $name);
    }

    public function patch(string $uri, mixed $handler, array $middleware = [], ?string $name = null): static
    {
        return $this->addRoute('PATCH', $uri, $handler, $middleware, $name);
    }

    public function delete(string $uri, mixed $handler, array $middleware = [], ?string $name = null): static
    {
        return $this->addRoute('DELETE', $uri, $handler, $middleware, $name);
    }

    public function any(string $uri, mixed $handler, array $middleware = [], ?string $name = null): static
    {
        foreach (['GET','POST','PUT','PATCH','DELETE'] as $method) {
            $this->addRoute($method, $uri, $handler, $middleware, $name);
        }
        return $this;
    }

    /**
     * Group routes under a shared prefix and/or middleware stack.
     */
    public function group(array $attributes, callable $callback): void
    {
        $previousPrefix     = $this->currentPrefix;
        $previousMiddleware = $this->currentMiddleware;

        $this->currentPrefix     .= '/' . ltrim($attributes['prefix'] ?? '', '/');
        $this->currentMiddleware  = array_merge(
            $this->currentMiddleware,
            $attributes['middleware'] ?? []
        );

        $callback($this);

        $this->currentPrefix      = $previousPrefix;
        $this->currentMiddleware  = $previousMiddleware;
    }

    // ── Dispatch ──────────────────────────────────────────────────────────────

    public function dispatch(Request $request, Response $response, Application $app): Response
    {
        $method = strtoupper($request->method());
        $uri    = '/' . trim($request->path(), '/');

        // Support _method override (PUT/PATCH/DELETE from forms)
        if ($method === 'POST' && $request->input('_method')) {
            $method = strtoupper($request->input('_method'));
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method && $route['method'] !== 'ANY') {
                continue;
            }

            $params = $this->matchUri($route['pattern'], $uri);
            if ($params === false) {
                continue;
            }

            $request->setRouteParams($params);

            // Build middleware pipeline and dispatch
            $handler = $this->resolveHandler($route['handler'], $app);
            $pipeline = new \App\Middleware\Pipeline($app, $route['middleware']);

            return $pipeline->send($request, $response)->then($handler);
        }

        // 404
        return $response->status(404)->view('errors/404');
    }

    // ── Named route URL generation ─────────────────────────────────────────

    public function url(string $name, array $params = []): string
    {
        if (!isset($this->namedRoutes[$name])) {
            throw new \InvalidArgumentException("No route named [{$name}].");
        }

        $pattern = $this->namedRoutes[$name];

        // Replace {param} and {param?} with values
        $url = preg_replace_callback('/\{(\w+)\??\}/', function ($m) use (&$params) {
            $key = $m[1];
            if (isset($params[$key])) {
                $val = $params[$key];
                unset($params[$key]);
                return $val;
            }
            return '';
        }, $pattern);

        // Append remaining params as query string
        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        return rtrim($url, '/') ?: '/';
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function addRoute(string $method, string $uri, mixed $handler, array $middleware, ?string $name): static
    {
        $fullUri    = '/' . trim($this->currentPrefix . '/' . ltrim($uri, '/'), '/');
        $allMiddle  = array_merge($this->currentMiddleware, $middleware);

        $this->routes[] = [
            'method'     => $method,
            'pattern'    => $fullUri ?: '/',
            'handler'    => $handler,
            'middleware' => $allMiddle,
            'name'       => $name,
        ];

        if ($name !== null) {
            $this->namedRoutes[$name] = $fullUri;
        }

        return $this;
    }

    /**
     * Convert route pattern to regex and match.
     * Returns array of named params on match, false on no match.
     */
    private function matchUri(string $pattern, string $uri): array|false
    {
        // Convert {param...} into a slash-inclusive capture for nested paths.
        $regex = preg_replace('/\{(\w+)\.\.\.\}/', '(?P<$1>.+)', $pattern);
        // Convert {param} → a single path segment.
        $regex = preg_replace('/\{(\w+)\}/', '(?P<$1>[^/]+)', $regex);
        // Optional params {param?}
        $regex = preg_replace('/\{(\w+)\?\}/', '(?P<$1>[^/]*)?', $regex);
        $regex = '#^' . $regex . '$#u';

        if (!preg_match($regex, $uri, $matches)) {
            return false;
        }

        // Return only named captures
        return array_filter($matches, fn($k) => !is_int($k), ARRAY_FILTER_USE_KEY);
    }

    private function resolveHandler(mixed $handler, Application $app): callable
    {
        if (is_callable($handler)) {
            return $handler;
        }

        if (is_string($handler) && str_contains($handler, '@')) {
            [$class, $method] = explode('@', $handler, 2);
            $fullClass = str_starts_with($class, '\\') ? $class : 'App\\Controllers\\' . $class;
            $controller = $app->make($fullClass);
            return fn(Request $req, Response $res) => $controller->$method($req, $res);
        }

        throw new \InvalidArgumentException("Invalid route handler: " . var_export($handler, true));
    }
}
