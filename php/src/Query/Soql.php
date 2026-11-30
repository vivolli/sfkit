<?php

declare(strict_types=1);

namespace SfKit\Query;

use DateTimeInterface;
use DateTimeZone;

final class Soql
{
    /** Escapa string para literal SOQL (sem aspas). */
    public static function escape(string $value): string
    {
        return strtr($value, [
            '\\' => '\\\\', "'" => "\\'", '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t', "\x08" => '\\b', "\x0c" => '\\f',
        ]);
    }

    /** Converte valor PHP em literal SOQL seguro. */
    public static function literal(mixed $v): string
    {
        return match (true) {
            $v === null => 'null',
            is_bool($v) => $v ? 'true' : 'false',
            is_int($v), is_float($v) => (string) $v,
            $v instanceof Raw => (string) $v,
            $v instanceof DateTimeInterface => (clone \DateTimeImmutable::createFromInterface($v))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            is_array($v) => '(' . implode(', ', array_map(self::literal(...), $v)) . ')',
            $v instanceof \Stringable, is_string($v) => "'" . self::escape((string) $v) . "'",
            default => throw new \InvalidArgumentException('Tipo não suportado em SOQL: ' . get_debug_type($v)),
        };
    }

    /** Valida nome de campo/objeto (evita injeção). Aceita relacionamentos: Account.Owner.Name */
    public static function identifier(string $name): string
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z][A-Za-z0-9_]*)*$/', $name)) {
            throw new \InvalidArgumentException("Identificador SOQL inválido: $name");
        }

        return $name;
    }
}
