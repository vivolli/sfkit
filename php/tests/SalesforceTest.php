<?php

declare(strict_types=1);

namespace SfKit\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use SfKit\Auth\ClientCredentialsAuthenticator;
use SfKit\Config;
use SfKit\Exception\NotFoundException;
use SfKit\Http\HttpFactory;
use SfKit\Salesforce;
use SfKit\Tests\Support\FakeClient;

final class SalesforceTest extends TestCase
{
    private function make(FakeClient $fake): Salesforce
    {
        $f = new Psr17Factory();
        $cfg = new Config('https://x.my.salesforce.com', 'v65.0', 2, 1);
        $http = new HttpFactory($fake, $f, $f);

        return Salesforce::fromAuthenticator(new ClientCredentialsAuthenticator($http, $cfg, 'id', 'secret'), $cfg, $http);
    }

    public function testQueryPaginates(): void
    {
        $fake = (new FakeClient())
            ->push(200, FakeClient::token())
            ->push(200, ['totalSize' => 3, 'done' => false, 'nextRecordsUrl' => '/services/data/v65.0/query/01g-2000', 'records' => [['Id' => '1'], ['Id' => '2']]], ['Sforce-Limit-Info' => 'api-usage=10/15000'])
            ->push(200, ['totalSize' => 3, 'done' => true, 'records' => [['Id' => '3']]]);
        $sf = $this->make($fake);

        $ids = $sf->query('Account')->select('Id')->get()->pluck('Id');
        $this->assertSame(['1', '2', '3'], $ids);
        $this->assertSame(10, $sf->apiUsage()->used);
        $this->assertStringContainsString('query?q=SELECT%20Id%20FROM%20Account', (string) $fake->requests[1]->getUri());
    }

    public function testRefreshesTokenOn401(): void
    {
        $fake = (new FakeClient())
            ->push(200, FakeClient::token())
            ->push(401, [['errorCode' => 'INVALID_SESSION_ID', 'message' => 'expired']])
            ->push(200, FakeClient::token())
            ->push(201, ['id' => '001X', 'success' => true]);

        $this->assertSame('001X', $this->make($fake)->sobjects()->create('Account', ['Name' => 'Acme']));
    }

    public function testNotFoundException(): void
    {
        $fake = (new FakeClient())->push(200, FakeClient::token())->push(404, [['errorCode' => 'NOT_FOUND', 'message' => 'x']]);
        $this->expectException(NotFoundException::class);
        $this->make($fake)->sobjects()->get('Account', '001');
    }

    public function testRetriesOn503(): void
    {
        $fake = (new FakeClient())->push(200, FakeClient::token())->push(503, '')->push(200, ['sobjects' => []]);
        $this->assertSame(['sobjects' => []], $this->make($fake)->sobjects()->describeGlobal());
    }

    public function testCompositeChunksAt200(): void
    {
        $fake = (new FakeClient())->push(200, FakeClient::token())
            ->push(200, array_fill(0, 200, ['success' => true]))
            ->push(200, array_fill(0, 50, ['success' => true]));
        $res = $this->make($fake)->composite()->createMany('Account', array_fill(0, 250, ['Name' => 'x']));
        $this->assertCount(250, $res);
    }
}
