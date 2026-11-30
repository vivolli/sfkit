<?php

declare(strict_types=1);

namespace SfKit\Server;

/**
 * Roteador simples. Padrões: "/orders", "/orders/{id}", "/files/{name:[a-z.]+}".
 * Normalmente você usa pelo App ($app->get(...)); o Router existe separado para ser testável.
 */
final class Router
{
    /** @var list<array{method:string,regex:string,names:list<string>,handler:callable,middleware:list<mixed>}> */
    private array $routes = [];
    private string $prefix = '';
    /** @var list<mixed> */
    private array $groupMiddleware = [];

    /** @param list<mixed> $middleware */
    public function add(string $method, string $pattern, callable $handler, array $middleware = []): void
    {
        $full = '/' . trim($this->prefix . '/' . trim($pattern, '/'), '/');
        $names = [];
        $regex = preg_replace_callback('#\{(\w+)(?::([^}]+))?\}#', static function ($m) use (&$names) {
            $names[] = $m[1];

            return '(' . ($m[2] ?? '[^/]+') . ')';
        }, $full);
        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . $regex . '/?$#',
            'names' => $names,
            'handler' => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    /** Agrupa rotas sob um prefixo e/ou middlewares. @param list<mixed> $middleware */
    public function group(string $prefix, callable $define, array $middleware = []): void
    {
        [$p, $m] = [$this->prefix, $this->groupMiddleware];
        $this->prefix = rtrim($p . '/' . trim($prefix, '/'), '/');
        $this->groupMiddleware = array_merge($m, $middleware);
        try {
            $define($this);
        } finally {
            [$this->prefix, $this->groupMiddleware] = [$p, $m];
        }
    }

    /**
     * @return array{handler:callable,params:array<string,string>,middleware:list<mixed>}
     * @throws HttpException 404 (rota inexistente) ou 405 (método não permitido)
     */
    public function match(string $method, string $path): array
    {
        $allowed = [];
        foreach ($this->routes as $r) {
            if (preg_match($r['regex'], $path, $m)) {
                if ($r['method'] === strtoupper($method)) {
                    array_shift($m);
                    $params = [];
                    foreach ($r['names'] as $i => $n) {
                        $params[$n] = rawurldecode($m[$i]);
                    }

                    return ['handler' => $r['handler'], 'params' => $params, 'middleware' => $r['middleware']];
                }
                $allowed[] = $r['method'];
            }
        }
        if ($allowed) {
            throw new HttpException(405, 'Método não permitido. Use: ' . implode(', ', array_unique($allowed)), 'METHOD_NOT_ALLOWED');
        }
        throw new HttpException(404, "Rota não encontrada: $method $path", 'ROUTE_NOT_FOUND');
    }
}
