<?php

declare(strict_types=1);

namespace SfKit\Server\Middleware;

use Psr\SimpleCache\CacheInterface;
use SfKit\Server\HttpException;
use SfKit\Server\Request;
use SfKit\Server\Response;
use SfKit\Server\Signature;

/**
 * Só deixa passar chamadas assinadas pelo seu Salesforce (Apex SfKitSigner).
 *
 *   $app->use(new VerifySignature(getenv('SFKIT_SECRET')));
 *
 * - `$secrets` aceita lista: facilita rotação de segredo (aceita o novo e o antigo).
 * - Rejeita timestamps fora da janela ($tolerance, padrão 300s) => limita replay.
 * - Com `$replayCache` (PSR-16) também rejeita o mesmo X-SfKit-Request-Id usado duas vezes.
 * - Opcional: `$allowedOrgIds` restringe a orgs específicas.
 */
final class VerifySignature implements MiddlewareInterface
{
    /** @var list<string> */
    private array $secrets;

    /** @param string|list<string> $secrets @param list<string> $allowedOrgIds */
    public function __construct(
        string|array $secrets,
        private readonly int $tolerance = 300,
        private readonly ?CacheInterface $replayCache = null,
        private readonly array $allowedOrgIds = [],
        private readonly ?\Closure $clock = null,
    ) {
        $this->secrets = array_values(array_filter((array) $secrets, static fn ($s) => $s !== ''));
        if (!$this->secrets) {
            throw new \InvalidArgumentException('VerifySignature precisa de ao menos um segredo.');
        }
    }

    public function handle(Request $request, callable $next): Response
    {
        $ts = $request->header('x-sfkit-timestamp');
        $sig = $request->header('x-sfkit-signature');
        if ($ts === null || $sig === null || !ctype_digit($ts)) {
            throw new HttpException(401, 'Requisição sem assinatura.', 'MISSING_SIGNATURE');
        }
        $now = $this->clock ? ($this->clock)() : time();
        if (abs($now - (int) $ts) > $this->tolerance) {
            throw new HttpException(401, 'Assinatura expirada (confira o relógio dos servidores).', 'SIGNATURE_EXPIRED');
        }

        $ok = false;
        foreach ($this->secrets as $secret) {
            $ok = hash_equals(Signature::forRequest($secret, $request), $sig) || $ok;
        }
        if (!$ok) {
            throw new HttpException(401, 'Assinatura inválida.', 'INVALID_SIGNATURE');
        }

        if ($this->allowedOrgIds && !in_array((string) $request->salesforceOrgId(), $this->allowedOrgIds, true)) {
            throw new HttpException(403, 'Org não autorizada.', 'ORG_NOT_ALLOWED');
        }

        if ($this->replayCache && ($rid = $request->requestId())) {
            $key = 'sfkit.rid.' . hash('sha256', $rid);
            if ($this->replayCache->has($key)) {
                throw new HttpException(401, 'Requisição repetida.', 'REPLAYED_REQUEST');
            }
            $this->replayCache->set($key, 1, $this->tolerance * 2);
        }

        return $next($request);
    }
}
