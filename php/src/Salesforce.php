<?php

declare(strict_types=1);

namespace SfKit;

use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use SfKit\Apex\ApexRest;
use SfKit\Auth\AuthenticatorInterface;
use SfKit\Auth\ClientCredentialsAuthenticator;
use SfKit\Auth\JwtBearerAuthenticator;
use SfKit\Auth\PasswordAuthenticator;
use SfKit\Auth\RefreshTokenAuthenticator;
use SfKit\Auth\TokenProvider;
use SfKit\Bulk\BulkApi;
use SfKit\Http\ApiClient;
use SfKit\Http\ApiUsage;
use SfKit\Http\HttpFactory;
use SfKit\Query\QueryBuilder;
use SfKit\Query\QueryResult;
use SfKit\Rest\Composite;
use SfKit\Rest\Rest;
use SfKit\Rest\SObjects;

/** Ponto de entrada do framework. */
final class Salesforce
{
    private ?SObjects $sobjects = null;
    private ?Rest $rest = null;
    private ?Composite $composite = null;
    private ?BulkApi $bulk = null;
    private ?ApexRest $apex = null;

    public function __construct(public readonly ApiClient $api)
    {
    }

    public static function fromAuthenticator(AuthenticatorInterface $auth, Config $config, HttpFactory $http, ?CacheInterface $cache = null, ?LoggerInterface $logger = null): self
    {
        return new self(new ApiClient($http, new TokenProvider($auth, $cache, $config->tokenTtl), $config, $logger));
    }

    public static function withJwt(string $clientId, string $username, string $privateKey, ?Config $config = null, ?HttpFactory $http = null, ?CacheInterface $cache = null, ?LoggerInterface $logger = null): self
    {
        $config ??= new Config();
        $http ??= HttpFactory::discover();

        return self::fromAuthenticator(new JwtBearerAuthenticator($http, $config, $clientId, $username, $privateKey), $config, $http, $cache, $logger);
    }

    public static function withClientCredentials(string $clientId, string $clientSecret, Config $config, ?HttpFactory $http = null, ?CacheInterface $cache = null, ?LoggerInterface $logger = null): self
    {
        $http ??= HttpFactory::discover();

        return self::fromAuthenticator(new ClientCredentialsAuthenticator($http, $config, $clientId, $clientSecret), $config, $http, $cache, $logger);
    }

    public static function withRefreshToken(string $clientId, ?string $clientSecret, string $refreshToken, ?Config $config = null, ?HttpFactory $http = null, ?CacheInterface $cache = null, ?LoggerInterface $logger = null): self
    {
        $config ??= new Config();
        $http ??= HttpFactory::discover();

        return self::fromAuthenticator(new RefreshTokenAuthenticator($http, $config, $clientId, $clientSecret, $refreshToken), $config, $http, $cache, $logger);
    }

    public static function withPassword(string $clientId, string $clientSecret, string $username, string $passwordAndToken, ?Config $config = null, ?HttpFactory $http = null, ?CacheInterface $cache = null): self
    {
        $config ??= new Config();
        $http ??= HttpFactory::discover();

        return self::fromAuthenticator(new PasswordAuthenticator($http, $config, $clientId, $clientSecret, $username, $passwordAndToken), $config, $http, $cache);
    }

    /** Query builder: $sf->query('Account')->where(...)->get() */
    public function query(string $object): QueryBuilder
    {
        return (new QueryBuilder(
            fn (string $soql, bool $all, ?\Closure $mapper): QueryResult => $this->rest()->query($soql, $all, $mapper),
        ))->from($object);
    }

    /** SOQL cru: $sf->soql('SELECT Id FROM Account LIMIT 5') */
    public function soql(string $soql, bool $includeDeleted = false): QueryResult
    {
        return $this->rest()->query($soql, $includeDeleted);
    }

    public function sobjects(): SObjects
    {
        return $this->sobjects ??= new SObjects($this->api);
    }

    public function rest(): Rest
    {
        return $this->rest ??= new Rest($this->api);
    }

    public function composite(): Composite
    {
        return $this->composite ??= new Composite($this->api);
    }

    public function bulk(): BulkApi
    {
        return $this->bulk ??= new BulkApi($this->api);
    }

    public function apex(): ApexRest
    {
        return $this->apex ??= new ApexRest($this->api);
    }

    public function limits(): array
    {
        return $this->rest()->limits();
    }

    /** Uso de API segundo o último response (header Sforce-Limit-Info). */
    public function apiUsage(): ?ApiUsage
    {
        return $this->api->lastUsage;
    }
}
