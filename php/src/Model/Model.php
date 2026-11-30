<?php

declare(strict_types=1);

namespace SfKit\Model;

use SfKit\Query\QueryBuilder;
use SfKit\Salesforce;

/**
 * Active Record leve para sObjects.
 *
 *   final class Account extends Model { protected static string $sobject = 'Account'; }
 *   Model::setConnection($sf);
 *   $a = Account::find('001...'); $a->Name = 'Novo'; $a->save();
 *   Account::query()->where('Industry','Retail')->get();
 */
abstract class Model implements \JsonSerializable
{
    protected static string $sobject = '';
    /** Campos do SELECT. Vazio = todos (via describe, em cache). @var list<string> */
    protected static array $fields = [];
    /** Campos que nunca são enviados em create/update. */
    protected static array $readOnly = ['Id', 'IsDeleted', 'CreatedDate', 'CreatedById', 'LastModifiedDate', 'LastModifiedById', 'SystemModstamp', 'LastActivityDate', 'LastViewedDate', 'LastReferencedDate'];

    private static ?Salesforce $connection = null;

    /** @var array<string,mixed> */
    private array $attributes = [];
    /** @var array<string,mixed> */
    private array $original = [];

    final public function __construct(array $attributes = [])
    {
        $this->attributes = $attributes;
    }

    public static function setConnection(Salesforce $sf): void
    {
        self::$connection = $sf;
    }

    protected static function sf(): Salesforce
    {
        return self::$connection ?? throw new \LogicException('Chame Model::setConnection($sf) antes de usar models.');
    }

    public static function sobject(): string
    {
        return static::$sobject ?: (new \ReflectionClass(static::class))->getShortName();
    }

    public static function query(): QueryBuilder
    {
        $sf = static::sf();
        $fields = static::$fields ?: $sf->sobjects()->fieldNames(static::sobject());

        return $sf->query(static::sobject())->select(...$fields)->hydrate(static fn (array $r) => static::hydrateRecord($r));
    }

    public static function find(string $id): ?static
    {
        try {
            return static::hydrateRecord(static::sf()->sobjects()->get(static::sobject(), $id, static::$fields ?: null));
        } catch (\SfKit\Exception\NotFoundException) {
            return null;
        }
    }

    public static function create(array $attributes): static
    {
        $m = new static($attributes);
        $m->save();

        return $m;
    }

    public static function hydrateRecord(array $record): static
    {
        unset($record['attributes']);
        $m = new static($record);
        $m->original = $record;

        return $m;
    }

    public function exists(): bool
    {
        return isset($this->attributes['Id']);
    }

    public function save(): static
    {
        $sobjects = static::sf()->sobjects();
        if ($this->exists()) {
            $dirty = $this->dirty();
            if ($dirty) {
                $sobjects->update(static::sobject(), $this->attributes['Id'], $dirty);
            }
        } else {
            $this->attributes['Id'] = $sobjects->create(static::sobject(), $this->writable($this->attributes));
        }
        $this->original = $this->attributes;

        return $this;
    }

    public function delete(): void
    {
        static::sf()->sobjects()->delete(static::sobject(), $this->attributes['Id'] ?? throw new \LogicException('Registro sem Id.'));
    }

    public function refresh(): static
    {
        $this->attributes = $this->original = static::sf()->sobjects()->get(static::sobject(), (string) $this->attributes['Id']);
        unset($this->attributes['attributes'], $this->original['attributes']);

        return $this;
    }

    /** @return array<string,mixed> */
    public function dirty(): array
    {
        $d = [];
        foreach ($this->attributes as $k => $v) {
            if (!array_key_exists($k, $this->original) || $this->original[$k] !== $v) {
                $d[$k] = $v;
            }
        }

        return $this->writable($d);
    }

    public function toArray(): array
    {
        return $this->attributes;
    }

    public function jsonSerialize(): array
    {
        return $this->attributes;
    }

    public function __get(string $k): mixed
    {
        return $this->attributes[$k] ?? null;
    }

    public function __set(string $k, mixed $v): void
    {
        $this->attributes[$k] = $v;
    }

    public function __isset(string $k): bool
    {
        return isset($this->attributes[$k]);
    }

    /** @param array<string,mixed> $a */
    private function writable(array $a): array
    {
        return array_filter($a, static fn ($k) => !in_array($k, static::$readOnly, true) && !is_array($a[$k] ?? null), ARRAY_FILTER_USE_KEY);
    }
}
