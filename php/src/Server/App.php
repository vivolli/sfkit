<?php

declare(strict_types=1);

namespace SfKit\Server;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SfKit\Exception\ApiException;
use SfKit\Server\Middleware\MiddlewareInterface;

/**
 * Micro-framework HTTP para o PHP funcionar como backend do LWC.
 *
 *   // public/index.php
 *   $app = new App();
 *   $app->use(new VerifySignature(getenv('SFKIT_SECRET')));
 *
 *   $app->get('/orders', fn(Request $r) => $db->orders($r->query('status')));
 *   $app->post('/orders', function (Request $r) use ($sf) {
 *       $d = $r->require('accountId', 'total');
 *       return Response::json(['id' => $sf->sobjects()->create('Order__c', $d)], 201);
 *   });
 *   $app->run();
 *
 * O que o handler pode retornar: Response | array/objeto/escalar (vira JSON 200) | null (204).
 * Erros: lance HttpException; qualquer outro Throwable vira 500 (sem vazar detalhes, a não ser em debug).
 */
final class App
{
    private Router $router;
    /** @var list<MiddlewareInterface|callable> */
    private array $middleware = [];
    private LoggerInterface $logger;

    public function __construct(?LoggerInterface $logger = null, private readonly bool $debug = false, private readonly string $basePath = '')
    {
        $this->router = new Router();
        $this->logger = $logger ?? new NullLogger();
    }

    /** Middleware global (roda em todas as rotas, inclusive 404). */
    public function use(MiddlewareInterface|callable $middleware): self
    {
        $this->middleware[] = $middleware;

        return $this;
    }

    public function get(string $p, callable $h, array $mw = []): self
    {
        return $this->route('GET', $p, $h, $mw);
    }

    public function post(string $p, callable $h, array $mw = []): self
    {
        return $this->route('POST', $p, $h, $mw);
    }

    public function put(string $p, callable $h, array $mw = []): self
    {
        return $this->route('PUT', $p, $h, $mw);
    }

    public function patch(string $p, callable $h, array $mw = []): self
    {
        return $this->route('PATCH', $p, $h, $mw);
    }

    public function delete(string $p, callable $h, array $mw = []): self
    {
        return $this->route('DELETE', $p, $h, $mw);
    }

    public function route(string $method, string $pattern, callable $handler, array $middleware = []): self
    {
        $this->router->add($method, $pattern, $handler, $middleware);

        return $this;
    }

    /** $app->group('/orders', function (Router $r) { $r->add('GET', '/', ...); }, [new MeuMiddleware]); */
    public function group(string $prefix, callable $define, array $middleware = []): self
    {
        $this->router->group($prefix, $define, $middleware);

        return $this;
    }

    /** Processa uma Request e devolve a Response (nunca lança). Ideal para testes. */
    public function handle(Request $request): Response
    {
        try {
            $core = function (Request $r): Response {
                $m = $this->router->match($r->method, $r->path);
                $r = $r->withParams($m['params']);
                $final = fn (Request $req): Response => $this->toResponse(($m['handler'])($req));

                return $this->pipeline($m['middleware'], $final)($r);
            };

            return $this->pipeline($this->middleware, $core)($request);
        } catch (HttpException $e) {
            return Response::error($e->status, $e->getMessage(), $e->errorCode, $e->details);
        } catch (ApiException $e) {
            $this->logger->error('Erro Salesforce: ' . $e->getMessage(), ['request_id' => $request->requestId()]);

            return Response::error(502, $this->debug ? $e->getMessage() : 'Erro ao falar com o Salesforce.', 'SALESFORCE_ERROR');
        } catch (\Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e, 'request_id' => $request->requestId()]);

            return Response::error(500, $this->debug ? $e->getMessage() : 'Erro interno.', 'INTERNAL_ERROR');
        }
    }

    /** Lê a requisição real, processa e envia a resposta. Chame no final do index.php. */
    public function run(?Request $request = null): void
    {
        $this->handle($request ?? Request::fromGlobals($this->basePath))->send();
    }

    /** @param list<MiddlewareInterface|callable> $stack @param callable(Request):Response $core */
    private function pipeline(array $stack, callable $core): callable
    {
        return array_reduce(
            array_reverse($stack),
            static fn (callable $next, $mw) => static fn (Request $r): Response => $mw instanceof MiddlewareInterface ? $mw->handle($r, $next) : $mw($r, $next),
            $core,
        );
    }

    private function toResponse(mixed $result): Response
    {
        return match (true) {
            $result instanceof Response => $result,
            $result === null => Response::noContent(),
            default => Response::json($result),
        };
    }
}
