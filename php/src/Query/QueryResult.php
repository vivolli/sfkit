<?php

declare(strict_types=1);

namespace SfKit\Query;

use Closure;
use Generator;
use IteratorAggregate;
use SfKit\Http\ApiClient;

/**
 * Resultado de query com paginação transparente (nextRecordsUrl) via generator:
 * `foreach ($result as $row)` busca as páginas sob demanda, sem estourar memória.
 *
 * @implements IteratorAggregate<int,mixed>
 */
final class QueryResult implements IteratorAggregate
{
    /** @param array<string,mixed> $firstPage */
    public function __construct(
        private readonly ApiClient $api,
        private readonly array $firstPage,
        private readonly ?Closure $mapper = null,
    ) {
    }

    public function totalSize(): int
    {
        return (int) ($this->firstPage['totalSize'] ?? 0);
    }

    public function getIterator(): Generator
    {
        $page = $this->firstPage;
        while (true) {
            foreach ($page['records'] ?? [] as $record) {
                yield $this->mapper ? ($this->mapper)($record) : $record;
            }
            if (($page['done'] ?? true) || empty($page['nextRecordsUrl'])) {
                return;
            }
            $page = $this->api->json('GET', $page['nextRecordsUrl']);
        }
    }

    /** @return list<mixed> */
    public function all(): array
    {
        return iterator_to_array($this->getIterator(), false);
    }

    public function first(): mixed
    {
        foreach ($this->getIterator() as $row) {
            return $row;
        }

        return null;
    }

    /** @return list<mixed> */
    public function pluck(string $field): array
    {
        return array_map(static fn ($r) => is_array($r) ? ($r[$field] ?? null) : ($r->$field ?? null), $this->all());
    }
}
