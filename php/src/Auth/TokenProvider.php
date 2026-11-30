<?php

declare(strict_types=1);

namespace SfKit\Auth;

use Psr\SimpleCache\CacheInterface;

/** Mantém o token em memória e (opcional) em cache PSR-16 compartilhado entre requests. */
final class TokenProvider
{
    private ?Token $token = null;

    public function __construct(
        private readonly AuthenticatorInterface $authenticator,
        private readonly ?CacheInterface $cache = null,
        private readonly int $ttl = 1800,
    ) {
    }

    public function get(): Token
    {
        if ($this->token !== null) {
            return $this->token;
        }
        if ($this->cache !== null) {
            $cached = $this->cache->get($this->key());
            if (is_array($cached) && isset($cached['access_token'], $cached['instance_url'])) {
                return $this->token = Token::fromResponse($cached);
            }
        }

        return $this->refresh();
    }

    public function refresh(): Token
    {
        $this->token = $this->authenticator->authenticate();
        $this->cache?->set($this->key(), $this->token->toArray(), $this->ttl);

        return $this->token;
    }

    public function forget(): void
    {
        $this->token = null;
        $this->cache?->delete($this->key());
    }

    private function key(): string
    {
        return 'sfkit.token.' . hash('sha256', $this->authenticator->identity());
    }
}
