<?php

declare(strict_types=1);

namespace SfKit\Query;

/** Trecho SOQL inserido sem escape (ex.: Raw::of('LAST_N_DAYS:30'), Raw::of('2026-01-31')). */
final class Raw implements \Stringable
{
    private function __construct(private readonly string $sql)
    {
    }

    public static function of(string $sql): self
    {
        return new self($sql);
    }

    public function __toString(): string
    {
        return $this->sql;
    }
}
