<?php

declare(strict_types=1);

namespace SfKit;

final class Config
{
    public function __construct(
        /** https://login.salesforce.com | https://test.salesforce.com | https://SEUDOMINIO.my.salesforce.com */
        public readonly string $loginUrl = 'https://login.salesforce.com',
        public readonly string $apiVersion = 'v65.0',
        public readonly int $maxRetries = 3,
        public readonly int $retryBaseDelayMs = 400,
        public readonly int $tokenTtl = 1800,
        public readonly int $timeout = 30,
    ) {
    }
}
