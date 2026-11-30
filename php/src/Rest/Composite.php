<?php

declare(strict_types=1);

namespace SfKit\Rest;

use SfKit\Http\ApiClient;

/** Composite API, Batch API e sObject Collections (até 200 registros por chamada, em chunks automáticos). */
final class Composite
{
    private const CHUNK = 200;

    public function __construct(private readonly ApiClient $api)
    {
    }

    /**
     * Subrequests encadeados com referenceId (@{ref.id}).
     * Cada item: ['method'=>'POST','url'=>'/services/data/vXX/sobjects/Account','referenceId'=>'a','body'=>[...]]
     * @param list<array<string,mixed>> $requests
     */
    public function execute(array $requests, bool $allOrNone = false): array
    {
        return $this->api->json('POST', $this->api->dataPath('composite'), [
            'json' => ['allOrNone' => $allOrNone, 'compositeRequest' => $requests],
        ])['compositeResponse'];
    }

    /** Batch independente (até 25 subrequests). @param list<array<string,mixed>> $requests */
    public function batch(array $requests, bool $haltOnError = false): array
    {
        return $this->api->json('POST', $this->api->dataPath('composite/batch'), [
            'json' => ['haltOnError' => $haltOnError, 'batchRequests' => $requests],
        ]);
    }

    /** Cria N registros. @param list<array<string,mixed>> $records @return list<array<string,mixed>> */
    public function createMany(string $type, array $records, bool $allOrNone = false): array
    {
        return $this->collections('POST', $type, $records, $allOrNone);
    }

    /** Atualiza N registros (cada um precisa de 'Id'). */
    public function updateMany(string $type, array $records, bool $allOrNone = false): array
    {
        return $this->collections('PATCH', $type, $records, $allOrNone);
    }

    /** Upsert em massa por External ID. */
    public function upsertMany(string $type, string $externalIdField, array $records, bool $allOrNone = false): array
    {
        $out = [];
        foreach (array_chunk($records, self::CHUNK) as $chunk) {
            $out = array_merge($out, $this->api->json('PATCH', $this->api->dataPath("composite/sobjects/$type/$externalIdField"), [
                'json' => ['allOrNone' => $allOrNone, 'records' => $this->tag($type, $chunk)],
            ]));
        }

        return $out;
    }

    /** @param list<string> $ids */
    public function deleteMany(array $ids, bool $allOrNone = false): array
    {
        $out = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $out = array_merge($out, $this->api->json('DELETE', $this->api->dataPath('composite/sobjects'), [
                'query' => ['ids' => implode(',', $chunk), 'allOrNone' => $allOrNone ? 'true' : 'false'],
            ]));
        }

        return $out;
    }

    /** @param list<array<string,mixed>> $records */
    private function collections(string $method, string $type, array $records, bool $allOrNone): array
    {
        $out = [];
        foreach (array_chunk($records, self::CHUNK) as $chunk) {
            $out = array_merge($out, $this->api->json($method, $this->api->dataPath('composite/sobjects'), [
                'json' => ['allOrNone' => $allOrNone, 'records' => $this->tag($type, $chunk)],
            ]));
        }

        return $out;
    }

    /** @param list<array<string,mixed>> $records */
    private function tag(string $type, array $records): array
    {
        return array_map(static fn (array $r) => ['attributes' => ['type' => $type]] + $r, $records);
    }
}
