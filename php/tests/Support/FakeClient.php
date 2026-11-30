<?php

declare(strict_types=1);

namespace SfKit\Tests\Support;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Cliente PSR-18 falso: enfileira respostas e guarda as requests enviadas. */
final class FakeClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];
    /** @var list<ResponseInterface> */
    private array $queue = [];

    public function push(int $status, mixed $body = '', array $headers = []): self
    {
        $this->queue[] = new Response($status, $headers, is_string($body) ? $body : json_encode($body));

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return array_shift($this->queue) ?? throw new \RuntimeException('FakeClient: fila vazia para ' . $request->getMethod() . ' ' . $request->getUri());
    }

    public static function token(): array
    {
        return ['access_token' => 'tok', 'instance_url' => 'https://x.my.salesforce.com'];
    }
}
