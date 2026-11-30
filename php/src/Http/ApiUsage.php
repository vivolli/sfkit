<?php

declare(strict_types=1);

namespace SfKit\Http;

/** Lê o header Sforce-Limit-Info: "api-usage=25/15000". */
final class ApiUsage
{
    public function __construct(public readonly int $used, public readonly int $limit)
    {
    }

    public static function fromHeader(string $header): ?self
    {
        if (preg_match('#api-usage=(\d+)/(\d+)#', $header, $m)) {
            return new self((int) $m[1], (int) $m[2]);
        }

        return null;
    }

    public function remaining(): int
    {
        return max(0, $this->limit - $this->used);
    }
}
