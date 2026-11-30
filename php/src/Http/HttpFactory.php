<?php

declare(strict_types=1);

namespace SfKit\Http;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** Agrupa cliente PSR-18 + factories PSR-17. */
final class HttpFactory
{
    public function __construct(
        public readonly ClientInterface $client,
        public readonly RequestFactoryInterface $requests,
        public readonly StreamFactoryInterface $streams,
    ) {
    }

    /** Descobre automaticamente o que estiver instalado (Guzzle, Symfony, Nyholm...). */
    public static function discover(): self
    {
        return new self(
            Psr18ClientDiscovery::find(),
            Psr17FactoryDiscovery::findRequestFactory(),
            Psr17FactoryDiscovery::findStreamFactory(),
        );
    }
}
