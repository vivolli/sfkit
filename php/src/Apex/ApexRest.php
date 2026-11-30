<?php

declare(strict_types=1);

namespace SfKit\Apex;

use SfKit\Http\ApiClient;

/** Chama web services Apex customizados (@RestResource) e executa Apex anônimo. */
final class ApexRest
{
    public function __construct(private readonly ApiClient $api)
    {
    }

    /**
     * $sf->apex()->call('POST', '/MeuServico/v1/pedidos', ['id' => 1])
     * @param array<string,mixed> $query
     */
    public function call(string $method, string $path, mixed $body = null, array $query = []): mixed
    {
        $opts = [];
        if ($body !== null) {
            $opts['json'] = $body;
        }
        if ($query) {
            $opts['query'] = $query;
        }

        return $this->api->json($method, '/services/apexrest/' . ltrim($path, '/'), $opts);
    }

    /**
     * Chama um handler Apex (classe que implementa SfKitHandler) exposto em /services/apexrest/sfkit/v1/<Handler>.
     *
     *   $sf->apex()->handler('OrderHandler', 'POST', ['accountId' => '001...']);
     *   $sf->apex()->handler('OrderHandler', 'GET', null, ['status' => 'open'], 'extra/segmentos');
     *
     * @param array<string,mixed> $query
     * @return mixed o campo "data" devolvido pelo handler
     */
    public function handler(string $name, string $method = 'POST', mixed $body = null, array $query = [], string $subPath = ''): mixed
    {
        $path = 'sfkit/v1/' . rawurlencode($name) . ($subPath !== '' ? '/' . ltrim($subPath, '/') : '');
        $res = $this->call($method, $path, $body, $query);

        return is_array($res) && array_key_exists('data', $res) ? $res['data'] : $res;
    }

    /** Executa Apex anônimo (Tooling API). Requer permissão "Author Apex". */
    public function executeAnonymous(string $code): array
    {
        return $this->api->json('GET', $this->api->dataPath('tooling/executeAnonymous'), ['query' => ['anonymousBody' => $code]]);
    }

    /** Consulta Tooling API (ApexClass, ApexTrigger, ApexLog, ...). */
    public function tooling(string $soql): array
    {
        return $this->api->json('GET', $this->api->dataPath('tooling/query'), ['query' => ['q' => $soql]]);
    }
}
