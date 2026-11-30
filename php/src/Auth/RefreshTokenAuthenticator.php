<?php

declare(strict_types=1);

namespace SfKit\Auth;

use SfKit\Config;
use SfKit\Http\HttpFactory;

/** Web Server Flow: use o refresh_token obtido após o consentimento do usuário. */
final class RefreshTokenAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        HttpFactory $http,
        Config $config,
        private readonly string $clientId,
        private readonly ?string $clientSecret,
        private readonly string $refreshToken,
    ) {
        parent::__construct($http, $config);
    }

    public function identity(): string
    {
        return 'rt|' . $this->config->loginUrl . '|' . $this->clientId . '|' . substr(hash('sha256', $this->refreshToken), 0, 12);
    }

    public function authenticate(): Token
    {
        $form = ['grant_type' => 'refresh_token', 'client_id' => $this->clientId, 'refresh_token' => $this->refreshToken];
        if ($this->clientSecret !== null) {
            $form['client_secret'] = $this->clientSecret;
        }

        return $this->requestToken($form);
    }
}
