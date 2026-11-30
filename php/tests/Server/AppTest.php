<?php

declare(strict_types=1);

namespace SfKit\Tests\Server;

use PHPUnit\Framework\TestCase;
use SfKit\Server\App;
use SfKit\Server\HttpException;
use SfKit\Server\Middleware\VerifySignature;
use SfKit\Server\Request;
use SfKit\Server\Response;
use SfKit\Server\Signature;

final class AppTest extends TestCase
{
    private const SECRET = 's3cret';

    private function app(): App
    {
        $app = new App();
        $app->get('/orders/{id}', fn (Request $r) => ['id' => $r->param('id'), 'status' => $r->query('status', 'all')]);
        $app->post('/orders', fn (Request $r) => Response::json($r->require('accountId'), 201));
        $app->get('/boom', function () { throw new \RuntimeException('segredo interno'); });
        $app->get('/nf', function () { throw new HttpException(404, 'Não achei', 'NOPE'); });
        $app->get('/empty', fn () => null);

        return $app;
    }

    /** Monta request assinada exatamente como o Apex faz. */
    private function signed(string $method, string $path, string $query = '', string $body = '', ?int $ts = null, string $secret = self::SECRET): Request
    {
        $ts = (string) ($ts ?? time());
        $sig = Signature::sign($secret, Signature::canonical($ts, '005USER', '00DORG', $method, $path, $query, $body));

        return new Request($method, $path, $query, [
            'x-sfkit-timestamp' => $ts, 'x-sfkit-signature' => $sig, 'x-sfkit-user' => '005USER', 'x-sfkit-org' => '00DORG', 'x-sfkit-request-id' => 'rid-' . $path,
        ], $body);
    }

    public function testRouteParamsAndQuery(): void
    {
        $r = $this->app()->handle(new Request('GET', '/orders/a%20b', 'status=open'));
        $this->assertSame(200, $r->status);
        $this->assertSame('{"id":"a b","status":"open"}', $r->body);
    }

    public function testPostValidation(): void
    {
        $r = $this->app()->handle(new Request('POST', '/orders', '', [], '{}'));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('VALIDATION_ERROR', $r->body);
        $ok = $this->app()->handle(new Request('POST', '/orders', '', [], '{"accountId":"001"}'));
        $this->assertSame(201, $ok->status);
    }

    public function testErrorsAndStatusCodes(): void
    {
        $app = $this->app();
        $this->assertSame(404, $app->handle(new Request('GET', '/nao-existe'))->status);
        $this->assertSame(405, $app->handle(new Request('DELETE', '/orders'))->status);
        $this->assertSame(204, $app->handle(new Request('GET', '/empty'))->status);
        $this->assertStringContainsString('NOPE', $app->handle(new Request('GET', '/nf'))->body);
        $boom = $app->handle(new Request('GET', '/boom'));
        $this->assertSame(500, $boom->status);
        $this->assertSame(false, str_contains($boom->body, 'segredo interno'));
    }

    public function testSignatureMiddleware(): void
    {
        $app = $this->app()->use(new VerifySignature(self::SECRET));
        $this->assertSame(200, $app->handle($this->signed('GET', '/orders/1', 'status=open'))->status);
        $this->assertSame(201, $app->handle($this->signed('POST', '/orders', '', '{"accountId":"001"}'))->status);
        $this->assertStringContainsString('MISSING_SIGNATURE', $app->handle(new Request('GET', '/orders/1'))->body);
        $this->assertStringContainsString('INVALID_SIGNATURE', $app->handle($this->signed('GET', '/orders/1', '', '', null, 'outro'))->body);
        $this->assertStringContainsString('SIGNATURE_EXPIRED', $app->handle($this->signed('GET', '/orders/1', '', '', time() - 4000))->body);
    }

    public function testTamperedBodyIsRejected(): void
    {
        $app = $this->app()->use(new VerifySignature(self::SECRET));
        $good = $this->signed('POST', '/orders', '', '{"accountId":"001"}');
        $tampered = new Request('POST', '/orders', '', $good->headers, '{"accountId":"EVIL"}');
        $this->assertStringContainsString('INVALID_SIGNATURE', $app->handle($tampered)->body);
    }

    /** Vetor compartilhado com SfKitTest.cls (Apex): garante que Apex e PHP assinam igual. */
    public function testCrossLanguageVector(): void
    {
        $c = Signature::canonical('1700000000', '005000000000001', '00D000000000001', 'post', '/orders', 'a=1', '{"x":1}');
        $this->assertSame('1700000000\n005000000000001\n00D000000000001\nPOST\n/orders\na=1\n{"x":1}', str_replace("\n", '\n', $c));
        $this->assertSame('/9wtqFrHGajrhZYvMG5uBh40xCX/GDZdjhD6RK/4hA8=', Signature::sign('topsecret', $c));
    }

    public function testSecretRotation(): void
    {
        $app = $this->app()->use(new VerifySignature(['novo', self::SECRET]));
        $this->assertSame(200, $app->handle($this->signed('GET', '/orders/1'))->status);
    }
}
