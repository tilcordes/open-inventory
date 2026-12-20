<?php

declare(strict_types=1);

namespace OpenInventory\Http;

/**
 * Minimal router. Placeholders: {name} matches digits, {name:regex} a custom
 * pattern (quantifiers such as {64} are allowed inside the pattern).
 *
 * Route options:
 *  - auth (bool, default true): requires a signed-in user
 *  - guest (bool): only for visitors that are not signed in
 *  - setup (bool): only available while no user exists
 *  - always (bool): available before the setup is completed
 *  - permissions (list<string>): any of these permissions is required
 *  - password_change (bool): reachable while a password change is pending
 */
final class Router
{
    /** @var list<array{method:string,regex:string,controller:class-string,action:string,options:array<string,mixed>}> */
    private array $routes = [];

    /** @param array<string,mixed> $options */
    public function get(string $pattern, string $controller, string $action, array $options = []): void
    {
        $this->add('GET', $pattern, $controller, $action, $options);
    }

    /** @param array<string,mixed> $options */
    public function post(string $pattern, string $controller, string $action, array $options = []): void
    {
        $this->add('POST', $pattern, $controller, $action, $options);
    }

    /**
     * @param class-string $controller
     * @param array<string,mixed> $options
     */
    public function add(string $method, string $pattern, string $controller, string $action, array $options = []): void
    {
        $regex = preg_replace_callback(
            '#\{([a-z_]+)(?::((?:[^{}]|\{[^{}]*\})+))?\}#',
            static fn (array $m): string => '(?P<' . $m[1] . '>' . (($m[2] ?? '') !== '' ? $m[2] : '\d{1,9}') . ')',
            $pattern
        );
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'controller' => $controller,
            'action' => $action,
            'options' => $options + [
                'auth' => true,
                'guest' => false,
                'setup' => false,
                'always' => false,
                'permissions' => [],
                'password_change' => false,
            ],
        ];
    }

    /**
     * @return array{status:int,route?:array{method:string,regex:string,controller:class-string,action:string,options:array<string,mixed>},params?:array<string,string>}
     */
    public function match(string $method, string $path): array
    {
        $method = $method === 'HEAD' ? 'GET' : $method;
        $methodMismatch = false;
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $m) !== 1) {
                continue;
            }
            if ($route['method'] !== $method) {
                $methodMismatch = true;
                continue;
            }
            $params = [];
            foreach ($m as $key => $value) {
                if (is_string($key)) {
                    $params[$key] = $value;
                }
            }

            return ['status' => 200, 'route' => $route, 'params' => $params];
        }

        return ['status' => $methodMismatch ? 405 : 404];
    }
}
