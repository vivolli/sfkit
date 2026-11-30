<?php

declare(strict_types=1);

namespace SfKit\Rest;

use Closure;
use SfKit\Http\ApiClient;
use SfKit\Query\QueryResult;

/** Recursos REST gerais: SOQL, SOSL, limites, recent, versões, UI-agnostic. */
final class Rest
{
    public function __construct(private readonly ApiClient $api)
    {
    }

    public function query(string $soql, bool $includeDeleted = false, ?Closure $mapper = null): QueryResult
    {
        $page = $this->api->json('GET', $this->api->dataPath($includeDeleted ? 'queryAll' : 'query'), ['query' => ['q' => $soql]]);

        return new QueryResult($this->api, $page, $mapper);
    }

    /** SOSL: FIND {acme} IN ALL FIELDS RETURNING Account(Id,Name) */
    public function search(string $sosl): array
    {
        return $this->api->json('GET', $this->api->dataPath('search'), ['query' => ['q' => $sosl]])['searchRecords'] ?? [];
    }

    /** Explica o plano de execução de uma query (otimização). */
    public function explain(string $soql): array
    {
        return $this->api->json('GET', $this->api->dataPath('query'), ['query' => ['explain' => $soql]]);
    }

    /** Limites da org (chamadas de API, storage, e-mails...). */
    public function limits(): array
    {
        return $this->api->json('GET', $this->api->dataPath('limits'));
    }

    /** Versões de API suportadas pela org. */
    public function versions(): array
    {
        return $this->api->json('GET', '/services/data/');
    }

    /** Chamada REST arbitrária (escape hatch para qualquer endpoint). */
    public function call(string $method, string $path, array $options = []): mixed
    {
        return $this->api->json($method, str_starts_with($path, '/services') ? $path : $this->api->dataPath($path), $options);
    }
}
