<?php

declare(strict_types=1);

namespace SfKit\Auth;

use SfKit\Config;
use SfKit\Http\HttpFactory;

/** Client Credentials Flow. loginUrl deve ser o My Domain (https://x.my.salesforce.com). */
final class ClientCredentialsAuthenticator extends AbstractAuthenticator
{
    public function __construct(HttpFactory $http, Config $config, private readonly string $clientId, private readonly string $clientSecret)
    {
        parent::__construct($http, $config);
    }

    public function identity(): string
    {
        return 'cc|' . $this->config->loginUrl . '|' . $this->clientId;
    }

    public function authenticate(): Token
    {
        return $this->requestToken([
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);
    }
}
