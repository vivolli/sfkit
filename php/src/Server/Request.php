<?php

declare(strict_types=1);

namespace SfKit\Server;

/**
 * Requisição recebida pelo PHP (normalmente vinda do Apex via Named Credential).
 *
 * Imutável. Use nos handlers:
 *
 *   $app->get('/orders/{id}', function (Request $r) {
 *       $id    = $r->param('id');            // parâmetro da rota
 *       $page  = $r->query('page', 1);       // ?page=2
 *       $name  = $r->input('name');          // corpo JSON (ou query)
 *       $user  = $r->salesforceUserId();     // quem clicou no LWC
 *   });
 */
final class Request
{
    /** @var array<string,mixed>|null */
    private ?array $jsonCache = null;

    /**
     * @param array<string,string> $headers chaves em minúsculo
     * @param array<string,string> $params  parâmetros de rota ({id})
     */
    public function __construct(
        public readonly string $method,
        /** Caminho cru, sem o base path e sem query. Sempre começa com "/". */
        public readonly string $path,
        public readonly string $rawQuery = '',
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $params = [],
    ) {
    }

    /**
     * Monta a Request a partir de $_SERVER/php://input.
     * @param string $basePath prefixo onde o app está montado (ex.: "/api"), removido do path.
     */
    public static function fromGlobals(string $basePath = ''): self
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $basePath = rtrim($basePath, '/');
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with((string) $k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $k, 5)))] = (string) $v;
            }
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $s => $h) {
            if (isset($_SERVER[$s])) {
                $headers[$h] = (string) $_SERVER[$s];
            }
        }

        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $path === '' ? '/' : $path,
            (string) ($_SERVER['QUERY_STRING'] ?? ''),
            $headers,
            (string) file_get_contents('php://input'),
        );
    }

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** Parâmetro de rota: /orders/{id} -> param('id'). */
    public function param(string $name, ?string $default = null): ?string
    {
        return $this->params[$name] ?? $default;
    }

    /** Parâmetro da query string (?page=2). Sem $key devolve todos. */
    public function query(?string $key = null, mixed $default = null): mixed
    {
        parse_str($this->rawQuery, $q);

        return $key === null ? $q : ($q[$key] ?? $default);
    }

    /**
     * Corpo JSON decodificado. Corpo vazio = []. JSON inválido = HttpException 400.
     * @return array<string,mixed>
     */
    public function json(): array
    {
        if ($this->jsonCache !== null) {
            return $this->jsonCache;
        }
        if (trim($this->body) === '') {
            return $this->jsonCache = [];
        }
        try {
            $d = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new HttpException(400, 'Corpo JSON inválido.', 'INVALID_JSON');
        }

        return $this->jsonCache = is_array($d) ? $d : ['value' => $d];
    }

    /** Valor do corpo JSON; se ausente, tenta a query string. */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->json()[$key] ?? $this->query($key, $default);
    }

    /**
     * Garante que os campos existam (não vazios). Falhando, responde 422 listando os faltantes.
     * @return array<string,mixed> os valores dos campos pedidos
     */
    public function require(string ...$keys): array
    {
        $out = [];
        $missing = [];
        foreach ($keys as $k) {
            $v = $this->input($k);
            if ($v === null || $v === '') {
                $missing[] = $k;
            } else {
                $out[$k] = $v;
            }
        }
        if ($missing) {
            throw new HttpException(422, 'Campos obrigatórios ausentes: ' . implode(', ', $missing), 'VALIDATION_ERROR', ['missing' => $missing]);
        }

        return $out;
    }

    /** Id do usuário Salesforce que originou a chamada (assinado pelo Apex). */
    public function salesforceUserId(): ?string
    {
        return $this->header('x-sfkit-user');
    }

    /** Id da org Salesforce de origem. */
    public function salesforceOrgId(): ?string
    {
        return $this->header('x-sfkit-org');
    }

    /** Id de correlação (para logs dos dois lados). */
    public function requestId(): ?string
    {
        return $this->header('x-sfkit-request-id');
    }

    public function withParams(array $params): self
    {
        return new self($this->method, $this->path, $this->rawQuery, $this->headers, $this->body, $params);
    }
}
