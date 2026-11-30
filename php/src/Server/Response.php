<?php

declare(strict_types=1);

namespace SfKit\Server;

/** Resposta HTTP. Na maioria dos casos basta retornar array/objeto no handler (vira JSON 200). */
final class Response
{
    /** @param array<string,string> $headers */
    public function __construct(
        public readonly int $status = 200,
        public readonly array $headers = [],
        public readonly string $body = '',
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'application/json; charset=utf-8'], json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    /** Formato de erro padrão lido pelo Apex: {"error":{"code","message","details"}} */
    public static function error(int $status, string $message, string $code = 'ERROR', array $details = []): self
    {
        $err = ['code' => $code, 'message' => $message];
        if ($details) {
            $err['details'] = $details;
        }

        return self::json(['error' => $err], $status);
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->status, [$name => $value] + $this->headers, $this->body);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $k => $v) {
            header("$k: $v");
        }
        echo $this->body;
    }
}
