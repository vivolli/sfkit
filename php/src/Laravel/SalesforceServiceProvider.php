<?php

declare(strict_types=1);

namespace SfKit\Laravel;

use Illuminate\Support\ServiceProvider;
use SfKit\Config;
use SfKit\Model\Model;
use SfKit\Salesforce;

final class SalesforceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/salesforce.php', 'salesforce');

        $this->app->singleton(Salesforce::class, function ($app) {
            $c = $app['config']->get('salesforce');
            $config = new Config($c['login_url'], $c['api_version'], $c['max_retries']);
            $cache = $app['cache.store']; // Illuminate\Cache\Repository implementa PSR-16

            $sf = match ($c['auth']) {
                'jwt' => Salesforce::withJwt($c['client_id'], $c['username'], is_file((string) $c['private_key']) ? (string) file_get_contents($c['private_key']) : (string) $c['private_key'], $config, null, $cache, $app['log']),
                'client_credentials' => Salesforce::withClientCredentials($c['client_id'], $c['client_secret'], $config, null, $cache, $app['log']),
                'refresh_token' => Salesforce::withRefreshToken($c['client_id'], $c['client_secret'], $c['refresh_token'], $config, null, $cache, $app['log']),
                default => throw new \InvalidArgumentException('salesforce.auth inválido: ' . $c['auth']),
            };
            Model::setConnection($sf);

            return $sf;
        });
        $this->app->alias(Salesforce::class, 'salesforce');
    }

    public function boot(): void
    {
        $this->publishes([__DIR__ . '/../../config/salesforce.php' => config_path('salesforce.php')], 'salesforce-config');
    }
}
