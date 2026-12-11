<?php

declare(strict_types=1);

/** Very small path router: '/subscriptions/{id}/edit' style patterns. */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';

        $this->routes[] = [strtoupper($method), $regex, $handler];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';
        $path = rtrim($path, '/');
        if ($path === '') {
            $path = '/';
        }

        $method = strtoupper($method);
        $pathMatched = false;

        foreach ($this->routes as [$routeMethod, $regex, $handler]) {
            if (!preg_match($regex, $path, $matches)) {
                continue;
            }

            $pathMatched = true;
            if ($routeMethod !== $method) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (is_string($key)) {
                    // Trim after decoding: "%20" must not survive into ids.
                    $params[$key] = trim(rawurldecode((string) $value));
                }
            }

            $handler($params);

            return;
        }

        http_response_code($pathMatched ? 405 : 404);
        echo layout(
            view('error', [
                'title'   => $pathMatched ? 'Method not allowed' : 'Page not found',
                'message' => $pathMatched
                    ? 'That action is not allowed on this URL.'
                    : 'The page you requested does not exist.',
            ]),
            ['title' => $pathMatched ? '405' : '404'],
        );
    }
}
