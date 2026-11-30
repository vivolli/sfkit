<?php

declare(strict_types=1);

namespace SfKit\Auth;

final class Token
{
    public function __construct(
        public readonly string $accessToken,
        public readonly string $instanceUrl,
        public readonly ?string $refreshToken = null,
        public readonly string $tokenType = 'Bearer',
    ) {
    }

    /** @param array<string,mixed> $d */
    public static function fromResponse(array $d): self
    {
        return new self((string) $d['access_token'], (string) $d['instance_url'], $d['refresh_token'] ?? null, $d['token_type'] ?? 'Bearer');
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return ['access_token' => $this->accessToken, 'instance_url' => $this->instanceUrl, 'refresh_token' => $this->refreshToken, 'token_type' => $this->tokenType];
    }
}
