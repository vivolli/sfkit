<?php

declare(strict_types=1);

namespace SfKit\Auth;

use Psr\Http\Client\ClientExceptionInterface;
use SfKit\Config;
use SfKit\Exception\AuthenticationException;
use SfKit\Http\HttpFactory;

abstract class AbstractAuthenticator implements AuthenticatorInterface
{
    public function __construct(protected HttpFactory $http, protected Config $config)
    {
    }

    /** @param array<string,string> $form */
    protected function requestToken(array $form): Token
    {
        $req = $this->http->requests
            ->createRequest('POST', rtrim($this->config->loginUrl, '/') . '/services/oauth2/token')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withHeader('Accept', 'application/json')
            ->withBody($this->http->streams->createStream(http_build_query($form)));

        try {
            $res = $this->http->client->sendRequest($req);
        } catch (ClientExceptionInterface $e) {
            throw new AuthenticationException('Falha de rede na autenticação: ' . $e->getMessage(), 0, $e);
        }

        $data = json_decode((string) $res->getBody(), true);
        if ($res->getStatusCode() >= 400 || !is_array($data) || !isset($data['access_token'], $data['instance_url'])) {
            $err = is_array($data) ? (($data['error'] ?? 'erro') . ': ' . ($data['error_description'] ?? '')) : 'resposta inválida';
            throw new AuthenticationException('Autenticação Salesforce falhou (' . $res->getStatusCode() . ') ' . $err);
        }

        return Token::fromResponse($data);
    }
}
