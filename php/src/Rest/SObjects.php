<?php

declare(strict_types=1);

namespace SfKit\Rest;

use SfKit\Exception\SalesforceException;
use SfKit\Http\ApiClient;

/** CRUD e metadados de sObjects via REST API. */
final class SObjects
{
    /** @var array<string,list<string>> */
    private array $fieldCache = [];

    public function __construct(private readonly ApiClient $api)
    {
    }

    /** @param array<string,mixed> $data  @return string Id criado */
    public function create(string $type, array $data): string
    {
        $r = $this->api->json('POST', $this->api->dataPath('sobjects/' . $this->type($type)), ['json' => $data]);
        if (empty($r['success'])) {
            throw new SalesforceException('Criação falhou: ' . json_encode($r['errors'] ?? []));
        }

        return $r['id'];
    }

    /** @param list<string>|null $fields @return array<string,mixed> */
    public function get(string $type, string $id, ?array $fields = null): array
    {
        $opt = $fields ? ['query' => ['fields' => implode(',', $fields)]] : [];

        return $this->api->json('GET', $this->api->dataPath("sobjects/{$this->type($type)}/" . rawurlencode($id)), $opt);
    }

    /** @param array<string,mixed> $data */
    public function update(string $type, string $id, array $data): void
    {
        $this->api->request('PATCH', $this->api->dataPath("sobjects/{$this->type($type)}/" . rawurlencode($id)), ['json' => $data]);
    }

    /** Upsert por External ID. @return array{id:?string,created:bool} */
    public function upsert(string $type, string $externalIdField, string $externalId, array $data): array
    {
        $res = $this->api->request(
            'PATCH',
            $this->api->dataPath("sobjects/{$this->type($type)}/{$this->type($externalIdField)}/" . rawurlencode($externalId)),
            ['json' => $data],
        );
        $body = json_decode((string) $res->getBody(), true);

        return ['id' => $body['id'] ?? null, 'created' => $res->getStatusCode() === 201];
    }

    public function delete(string $type, string $id): void
    {
        $this->api->request('DELETE', $this->api->dataPath("sobjects/{$this->type($type)}/" . rawurlencode($id)));
    }

    /** Lista todos os objetos disponíveis. */
    public function describeGlobal(): array
    {
        return $this->api->json('GET', $this->api->dataPath('sobjects'));
    }

    public function describe(string $type): array
    {
        return $this->api->json('GET', $this->api->dataPath("sobjects/{$this->type($type)}/describe"));
    }

    /** Nomes de todos os campos (cache em memória) — útil para "SELECT tudo". @return list<string> */
    public function fieldNames(string $type): array
    {
        return $this->fieldCache[$type] ??= array_column($this->describe($type)['fields'], 'name');
    }

    /** Registros deletados no intervalo. */
    public function deleted(string $type, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $fmt = static fn (\DateTimeInterface $d) => \DateTimeImmutable::createFromInterface($d)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        return $this->api->json('GET', $this->api->dataPath("sobjects/{$this->type($type)}/deleted"), ['query' => ['start' => $fmt($start), 'end' => $fmt($end)]]);
    }

    /** Baixa um campo blob (ex.: Attachment.Body, ContentVersion.VersionData). */
    public function blob(string $type, string $id, string $field = 'Body'): string
    {
        return (string) $this->api->request('GET', $this->api->dataPath("sobjects/{$this->type($type)}/" . rawurlencode($id) . '/' . $this->type($field)), ['headers' => ['Accept' => '*/*']])->getBody();
    }

    /** Cria registro com arquivo (multipart) — ex.: ContentVersion. @param array<string,mixed> $meta */
    public function createWithFile(string $type, array $meta, string $binaryField, string $filename, string $contents, string $mime = 'application/octet-stream'): string
    {
        $b = 'sfkit' . bin2hex(random_bytes(8));
        $body = "--$b\r\nContent-Disposition: form-data; name=\"entity_content\"\r\nContent-Type: application/json\r\n\r\n"
            . json_encode($meta, JSON_THROW_ON_ERROR) . "\r\n"
            . "--$b\r\nContent-Disposition: form-data; name=\"$binaryField\"; filename=\"$filename\"\r\nContent-Type: $mime\r\n\r\n"
            . $contents . "\r\n--$b--";
        $r = $this->api->json('POST', $this->api->dataPath('sobjects/' . $this->type($type)), [
            'headers' => ['Content-Type' => "multipart/form-data; boundary=$b"],
            'body' => $body,
        ]);

        return $r['id'];
    }

    private function type(string $t): string
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $t)) {
            throw new \InvalidArgumentException("Nome inválido: $t");
        }

        return $t;
    }
}
