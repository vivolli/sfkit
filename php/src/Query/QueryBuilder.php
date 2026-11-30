<?php

declare(strict_types=1);

namespace SfKit\Query;

use Closure;

/**
 * Query builder fluente que gera SOQL seguro (valores escapados, identificadores validados).
 *
 *   $sf->query('Account')->select('Id','Name')->where('Industry','Technology')
 *      ->where('AnnualRevenue','>',1_000_000)->orderBy('Name')->limit(50)->get();
 */
final class QueryBuilder
{
    private const OPERATORS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'INCLUDES', 'EXCLUDES'];

    /** @var list<string> */
    private array $fields = [];
    /** @var list<array{string,string}> [bool, sql] */
    private array $wheres = [];
    /** @var list<string> */
    private array $orders = [];
    /** @var list<string> */
    private array $groups = [];
    private ?int $limit = null;
    private ?int $offset = null;
    private bool $all = false;
    private ?string $scope = null;
    private ?Closure $mapper = null;

    /** @param Closure(string,bool,?Closure):QueryResult|null $runner */
    public function __construct(private readonly ?Closure $runner = null, private ?string $object = null)
    {
    }

    public function from(string $object): self
    {
        $this->object = Soql::identifier($object);

        return $this;
    }

    public function select(string ...$fields): self
    {
        $this->fields = [];

        return $this->addSelect(...$fields);
    }

    public function addSelect(string ...$fields): self
    {
        foreach ($fields as $f) {
            $this->fields[] = Soql::identifier($f);
        }

        return $this;
    }

    /** Expressão crua: COUNT(Id), FORMAT(Amount), (SELECT Id FROM Contacts) ... */
    public function selectRaw(string $expr): self
    {
        $this->fields[] = $expr;

        return $this;
    }

    /** Subquery filha: ->withChildren('Contacts', fn($q) => $q->select('Id','Email')) */
    public function withChildren(string $relationship, Closure $cb): self
    {
        $sub = new self(null, Soql::identifier($relationship));
        $cb($sub);

        return $this->selectRaw('(' . $sub->toSoql() . ')');
    }

    /**
     * where('Name','Acme') | where('Amount','>',100) | where(fn($q) => $q->where(...)->orWhere(...))
     */
    public function where(string|Closure $field, mixed $operator = null, mixed $value = null): self
    {
        return $this->addWhere('AND', $field, $operator, $value, func_num_args());
    }

    public function orWhere(string|Closure $field, mixed $operator = null, mixed $value = null): self
    {
        return $this->addWhere('OR', $field, $operator, $value, func_num_args());
    }

    public function whereIn(string $field, array $values): self
    {
        return $this->raw('AND', Soql::identifier($field) . ' IN ' . Soql::literal(array_values($values ?: [null])));
    }

    public function whereNotIn(string $field, array $values): self
    {
        return $this->raw('AND', Soql::identifier($field) . ' NOT IN ' . Soql::literal(array_values($values ?: [null])));
    }

    public function whereNull(string $field): self
    {
        return $this->raw('AND', Soql::identifier($field) . ' = null');
    }

    public function whereNotNull(string $field): self
    {
        return $this->raw('AND', Soql::identifier($field) . ' != null');
    }

    public function whereRaw(string $sql): self
    {
        return $this->raw('AND', $sql);
    }

    public function orderBy(string $field, string $dir = 'ASC', ?string $nulls = null): self
    {
        $dir = strtoupper($dir) === 'DESC' ? 'DESC' : 'ASC';
        $o = Soql::identifier($field) . ' ' . $dir;
        if ($nulls !== null) {
            $o .= strtoupper($nulls) === 'FIRST' ? ' NULLS FIRST' : ' NULLS LAST';
        }
        $this->orders[] = $o;

        return $this;
    }

    public function groupBy(string ...$fields): self
    {
        foreach ($fields as $f) {
            $this->groups[] = Soql::identifier($f);
        }

        return $this;
    }

    public function limit(int $n): self
    {
        $this->limit = max(0, $n);

        return $this;
    }

    public function offset(int $n): self
    {
        $this->offset = max(0, $n);

        return $this;
    }

    /** Inclui registros deletados/arquivados (queryAll). */
    public function withDeleted(): self
    {
        $this->all = true;

        return $this;
    }

    /** USING SCOPE (Mine, Team, Everything ...) */
    public function scope(string $scope): self
    {
        $this->scope = Soql::identifier($scope);

        return $this;
    }

    public function hydrate(Closure $mapper): self
    {
        $this->mapper = $mapper;

        return $this;
    }

    public function toSoql(): string
    {
        if ($this->object === null) {
            throw new \LogicException('Defina o objeto com from() ou no construtor.');
        }
        $sql = 'SELECT ' . ($this->fields ? implode(', ', $this->fields) : 'Id') . ' FROM ' . $this->object;
        if ($this->scope) {
            $sql .= ' USING SCOPE ' . $this->scope;
        }
        if ($this->wheres) {
            $sql .= ' WHERE ' . $this->compileWheres($this->wheres);
        }
        if ($this->groups) {
            $sql .= ' GROUP BY ' . implode(', ', $this->groups);
        }
        if ($this->orders) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orders);
        }
        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }
        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return $sql;
    }

    public function __toString(): string
    {
        return $this->toSoql();
    }

    public function get(): QueryResult
    {
        return $this->run($this->toSoql(), $this->mapper);
    }

    public function first(): mixed
    {
        return (clone $this)->limit(1)->get()->first();
    }

    public function count(): int
    {
        $sql = 'SELECT COUNT() FROM ' . $this->object . ($this->wheres ? ' WHERE ' . $this->compileWheres($this->wheres) : '');

        return $this->run($sql)->totalSize();
    }

    /** @param list<array{string,string}> $wheres */
    private function compileWheres(array $wheres): string
    {
        $out = '';
        foreach ($wheres as $i => [$bool, $sql]) {
            $out .= ($i === 0 ? '' : " $bool ") . $sql;
        }

        return $out;
    }

    private function addWhere(string $bool, string|Closure $field, mixed $operator, mixed $value, int $argc): self
    {
        if ($field instanceof Closure) {
            $nested = new self(null, $this->object);
            $field($nested);

            return $nested->wheres ? $this->raw($bool, '(' . $this->compileWheres($nested->wheres) . ')') : $this;
        }
        if ($argc === 2) {
            [$value, $operator] = [$operator, '='];
        }
        $op = strtoupper((string) $operator);
        if (!in_array($op, self::OPERATORS, true)) {
            throw new \InvalidArgumentException("Operador SOQL inválido: $operator");
        }
        if (is_array($value) && in_array($op, ['INCLUDES', 'EXCLUDES'], true)) {
            $lit = '(' . implode(', ', array_map(static fn ($x) => Soql::literal($x), $value)) . ')';
        } else {
            $lit = Soql::literal($value);
        }

        return $this->raw($bool, Soql::identifier($field) . " $op " . $lit);
    }

    private function raw(string $bool, string $sql): self
    {
        $this->wheres[] = [$bool, $sql];

        return $this;
    }

    private function run(string $soql, ?Closure $mapper = null): QueryResult
    {
        if ($this->runner === null) {
            throw new \LogicException('Query builder sem executor (use $sf->query()).');
        }
        return ($this->runner)($soql, $this->all, $mapper);
    }
}
