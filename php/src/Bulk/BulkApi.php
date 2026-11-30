<?php

declare(strict_types=1);

namespace SfKit\Bulk;

use Generator;
use SfKit\Exception\SalesforceException;
use SfKit\Http\ApiClient;

/** Bulk API 2.0 — ingest (insert/update/upsert/delete/hardDelete) e query. */
final class BulkApi
{
    public function __construct(private readonly ApiClient $api)
    {
    }

    /**
     * Fluxo completo: cria job, envia CSV, fecha, espera e devolve resultados.
     *
     * @param iterable<array<string,mixed>> $rows
     * @return array{job:array<string,mixed>,successful:list<array<string,string>>,failed:list<array<string,string>>}
     */
    public function ingest(string $object, string $operation, iterable $rows, ?string $externalIdField = null, int $timeoutSeconds = 600): array
    {
        $job = $this->createIngestJob($object, $operation, $externalIdField);
        try {
            $this->api->request('PUT', $this->api->dataPath("jobs/ingest/{$job['id']}/batches"), [
                'headers' => ['Content-Type' => 'text/csv'],
                'body' => Csv::encode($rows),
            ]);
            $this->api->json('PATCH', $this->api->dataPath("jobs/ingest/{$job['id']}"), ['json' => ['state' => 'UploadComplete']]);
        } catch (\Throwable $e) {
            $this->abort($job['id']);
            throw $e;
        }
        $done = $this->waitIngest($job['id'], $timeoutSeconds);

        return [
            'job' => $done,
            'successful' => Csv::decode($this->csv("jobs/ingest/{$job['id']}/successfulResults")),
            'failed' => Csv::decode($this->csv("jobs/ingest/{$job['id']}/failedResults")),
        ];
    }

    /** @return array<string,mixed> */
    public function createIngestJob(string $object, string $operation, ?string $externalIdField = null): array
    {
        $body = ['object' => $object, 'operation' => $operation, 'contentType' => 'CSV', 'lineEnding' => 'LF'];
        if ($externalIdField !== null) {
            $body['externalIdFieldName'] = $externalIdField;
        }

        return $this->api->json('POST', $this->api->dataPath('jobs/ingest'), ['json' => $body]);
    }

    public function ingestStatus(string $jobId): array
    {
        return $this->api->json('GET', $this->api->dataPath("jobs/ingest/$jobId"));
    }

    public function abort(string $jobId): void
    {
        $this->api->json('PATCH', $this->api->dataPath("jobs/ingest/$jobId"), ['json' => ['state' => 'Aborted']]);
    }

    /** @return array<string,mixed> */
    public function waitIngest(string $jobId, int $timeoutSeconds = 600): array
    {
        return $this->poll(fn () => $this->ingestStatus($jobId), $timeoutSeconds);
    }

    /**
     * Query em massa; devolve linhas (arrays) em streaming, paginando por Sforce-Locator.
     * @return Generator<int,array<string,string>>
     */
    public function query(string $soql, bool $includeDeleted = false, int $timeoutSeconds = 600, int $maxRecordsPerPage = 50000): Generator
    {
        $job = $this->api->json('POST', $this->api->dataPath('jobs/query'), [
            'json' => ['operation' => $includeDeleted ? 'queryAll' : 'query', 'query' => $soql],
        ]);
        $this->poll(fn () => $this->api->json('GET', $this->api->dataPath("jobs/query/{$job['id']}")), $timeoutSeconds);

        $locator = null;
        do {
            $q = ['maxRecords' => $maxRecordsPerPage];
            if ($locator) {
                $q['locator'] = $locator;
            }
            $res = $this->api->request('GET', $this->api->dataPath("jobs/query/{$job['id']}/results"), ['query' => $q, 'headers' => ['Accept' => 'text/csv']]);
            yield from Csv::decode((string) $res->getBody());
            $locator = $res->getHeaderLine('Sforce-Locator');
            $locator = ($locator === '' || $locator === 'null') ? null : $locator;
        } while ($locator);
    }

    private function csv(string $path): string
    {
        return (string) $this->api->request('GET', $this->api->dataPath($path), ['headers' => ['Accept' => 'text/csv']])->getBody();
    }

    /** @param callable():array<string,mixed> $status */
    private function poll(callable $status, int $timeout): array
    {
        $start = time();
        $delay = 1;
        while (true) {
            $s = $status();
            if (in_array($s['state'], ['JobComplete', 'Failed', 'Aborted'], true)) {
                if ($s['state'] !== 'JobComplete') {
                    throw new SalesforceException("Job Bulk {$s['id']} terminou com estado {$s['state']}: " . ($s['errorMessage'] ?? ''));
                }

                return $s;
            }
            if (time() - $start > $timeout) {
                throw new SalesforceException("Timeout esperando job Bulk {$s['id']} (estado {$s['state']}).");
            }
            sleep($delay);
            $delay = min($delay + 1, 10);
        }
    }
}
