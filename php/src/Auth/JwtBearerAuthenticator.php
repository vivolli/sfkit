<?php

declare(strict_types=1);

namespace SfKit\Auth;

use SfKit\Config;
use SfKit\Exception\AuthenticationException;
use SfKit\Http\HttpFactory;

/** OAuth 2.0 JWT Bearer (server-to-server, sem interação). Ideal para integrações. */
final class JwtBearerAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        HttpFactory $http,
        Config $config,
        private readonly string $clientId,
        private readonly string $username,
        /** Conteúdo PEM da chave privada (ou "file:///caminho/key.pem") */
        private readonly string $privateKey,
        private readonly ?string $passphrase = null,
    ) {
        parent::__construct($http, $config);
    }

    public function identity(): string
    {
        return 'jwt|' . $this->config->loginUrl . '|' . $this->clientId . '|' . $this->username;
    }

    public function authenticate(): Token
    {
        return $this->requestToken([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $this->buildAssertion(),
        ]);
    }

    public function buildAssertion(?int $now = null): string
    {
        $now ??= time();
        $b64 = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');

        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)) . '.' . $b64(json_encode([
            'iss' => $this->clientId,
            'sub' => $this->username,
            'aud' => rtrim($this->config->loginUrl, '/'),
            'exp' => $now + 180,
        ], JSON_THROW_ON_ERROR));

        $key = openssl_pkey_get_private($this->privateKey, $this->passphrase ?? '');
        if ($key === false) {
            throw new AuthenticationException('Chave privada inválida para JWT Bearer.');
        }
        if (!openssl_sign($unsigned, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new AuthenticationException('Não foi possível assinar o JWT.');
        }

        return $unsigned . '.' . $b64($signature);
    }
}
