<?php

declare(strict_types=1);

namespace SfKit\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SfKit\Auth\TokenProvider;
use SfKit\Config;
use SfKit\Exception\ApiException;
use SfKit\Exception\NetworkException;

/**
 * Cliente de baixo nível: injeta Bearer, renova token em 401,
 * faz retry com backoff em 429/503 e converte erros em exceptions tipadas.
 */
final class ApiClient
{
    public ?ApiUsage $lastUsage = null;
    private LoggerInterface $logger;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly TokenProvider $tokens,
        private readonly Config $config,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function config(): Config
    {
        return $this->config;
    }

    /** "/sobjects/Account" -> "/services/data/v65.0/sobjects/Account" */
    public function dataPath(string $path = ''): string
    {
        return '/services/data/' . $this->config->apiVersion . '/' . ltrim($path, '/');
    }

    /**
     * @param array{query?:array<string,mixed>,json?:mixed,body?:string,headers?:array<string,string>} $options
     */
    public function request(string $method, string $path, array $options = []): ResponseInterface
    {
        $method = strtoupper($method);
        $attempt = 0;
        $refreshed = false;

        while (true) {
            $token = $this->tokens->get();
            $url = rtrim($token->instanceUrl, '/') . '/' . ltrim($path, '/');
            if (!empty($options['query'])) {
                $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($options['query'], '', '&', PHP_QUERY_RFC3986);
            }

            $req = $this->http->requests->createRequest($method, $url)
                ->withHeader('Authorization', 'Bearer ' . $token->accessToken)
                ->withHeader('Accept', 'application/json');

            foreach ($options['headers'] ?? [] as $k => $v) {
                $req = $req->withHeader($k, $v);
            }
            if (array_key_exists('json', $options)) {
                $req = $req->withHeader('Content-Type', 'application/json')
                    ->withBody($this->http->streams->createStream(json_encode($options['json'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
            } elseif (isset($options['body'])) {
                $req = $req->withBody($this->http->streams->createStream($options['body']));
            }

            try {
                $res = $this->http->client->sendRequest($req);
            } catch (ClientExceptionInterface $e) {
                if ($attempt < $this->config->maxRetries && $method === 'GET') {
                    $this->backoff(++$attempt);
                    continue;
                }
                throw new NetworkException('Falha de rede: ' . $e->getMessage(), 0, $e);
            }

            $status = $res->getStatusCode();
            if ($res->hasHeader('Sforce-Limit-Info')) {
                $this->lastUsage = ApiUsage::fromHeader($res->getHeaderLine('Sforce-Limit-Info')) ?? $this->lastUsage;
            }

            if ($status === 401 && !$refreshed) {
                $this->logger->info('Token expirado, renovando.');
                $this->tokens->refresh();
                $refreshed = true;
                continue;
            }

            $retryable = in_array($status, [429, 503], true) || (in_array($status, [502, 504], true) && $method === 'GET');
            if ($retryable && $attempt < $this->config->maxRetries) {
                $this->logger->warning("HTTP $status em $method $path, tentativa " . ($attempt + 1));
                $this->backoff(++$attempt, $res->getHeaderLine('Retry-After'));
                continue;
            }

            if ($status >= 400) {
                throw ApiException::fromResponse($status, (string) $res->getBody());
            }

            return $res;
        }
    }

    /** Request que devolve JSON decodificado (ou null em 204). */
    public function json(string $method, string $path, array $options = []): mixed
    {
        $body = (string) $this->request($method, $path, $options)->getBody();

        return $body === '' ? null : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }

    private function backoff(int $attempt, string $retryAfter = ''): void
    {
        $ms = $retryAfter !== '' && ctype_digit($retryAfter)
            ? (int) $retryAfter * 1000
            : $this->config->retryBaseDelayMs * (2 ** ($attempt - 1)) + random_int(0, 150);
        usleep(min($ms, 30000) * 1000);
    }
}
