<?php

declare(strict_types=1);

namespace SfKit\Bulk;

final class Csv
{
    /** @param iterable<array<string,mixed>> $rows */
    public static function encode(iterable $rows): string
    {
        $rows = is_array($rows) ? $rows : iterator_to_array($rows, false);
        if ($rows === []) {
            return '';
        }
        $headers = [];
        foreach ($rows as $r) {
            foreach (array_keys($r) as $k) {
                $headers[$k] = true;
            }
        }
        $headers = array_keys($headers);
        $h = fopen('php://temp', 'r+');
        fputcsv($h, $headers, ',', '"', '\\', "\n");
        foreach ($rows as $r) {
            fputcsv($h, array_map(static fn ($k) => self::cell($r[$k] ?? ''), $headers), ',', '"', '\\', "\n");
        }
        rewind($h);
        $out = stream_get_contents($h);
        fclose($h);

        return $out;
    }

    /** @return list<array<string,string>> */
    public static function decode(string $csv): array
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, $csv);
        rewind($h);
        $header = fgetcsv($h, 0, ',', '"', '\\');
        $rows = [];
        while ($header && ($line = fgetcsv($h, 0, ',', '"', '\\')) !== false) {
            if ($line === [null]) {
                continue;
            }
            $rows[] = array_combine($header, array_pad($line, count($header), ''));
        }
        fclose($h);

        return $rows;
    }

    private static function cell(mixed $v): string
    {
        return match (true) {
            $v === null => '',
            is_bool($v) => $v ? 'true' : 'false',
            $v instanceof \DateTimeInterface => \DateTimeImmutable::createFromInterface($v)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            default => (string) $v,
        };
    }
}
