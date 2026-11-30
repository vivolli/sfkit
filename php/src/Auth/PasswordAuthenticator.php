<?php

declare(strict_types=1);

namespace SfKit\Auth;

use SfKit\Config;
use SfKit\Http\HttpFactory;

/** Username-Password Flow (legado, desabilitado por padrão em orgs novas). Prefira JWT. */
final class PasswordAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        HttpFactory $http,
        Config $config,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $username,
        private readonly string $passwordWithSecurityToken,
    ) {
        parent::__construct($http, $config);
    }

    public function identity(): string
    {
        return 'pw|' . $this->config->loginUrl . '|' . $this->clientId . '|' . $this->username;
    }

    public function authenticate(): Token
    {
        return $this->requestToken([
            'grant_type' => 'password',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'username' => $this->username,
            'password' => $this->passwordWithSecurityToken,
        ]);
    }
}
