<?php

declare(strict_types=1);

namespace SfKit\Server\Middleware;

use SfKit\Server\Request;
use SfKit\Server\Response;

/**
 * Middleware: roda antes (e/ou depois) do handler.
 * Chame $next($request) para continuar, ou devolva uma Response para interromper.
 */
interface MiddlewareInterface
{
    /** @param callable(Request):Response $next */
    public function handle(Request $request, callable $next): Response;
}
