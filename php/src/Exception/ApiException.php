<?php

declare(strict_types=1);

namespace SfKit\Exception;

class ApiException extends SalesforceException
{
    /** @param list<array<string,mixed>> $errors */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly array $errors = [],
        public readonly string $rawBody = '',
    ) {
        parent::__construct($message, $statusCode);
    }

    public function errorCode(): ?string
    {
        return $this->errors[0]['errorCode'] ?? null;
    }

    public static function fromResponse(int $status, string $body): self
    {
        $data = json_decode($body, true);
        $errors = [];
        if (is_array($data)) {
            $errors = array_is_list($data) ? $data : [$data];
        }
        $first = $errors[0] ?? [];
        $msg = $first['message'] ?? $first['error_description'] ?? ($body !== '' ? $body : 'Erro HTTP ' . $status);
        $code = $first['errorCode'] ?? $first['error'] ?? null;
        $full = sprintf('Salesforce API %d%s: %s', $status, $code ? " [$code]" : '', $msg);

        return match (true) {
            $status === 429 || $code === 'REQUEST_LIMIT_EXCEEDED' => new RateLimitException($full, $status, $errors, $body),
            $status === 404 => new NotFoundException($full, $status, $errors, $body),
            default => new self($full, $status, $errors, $body),
        };
    }
}
