<?php

declare(strict_types=1);

namespace SfKit\Server;

/**
 * Assinatura HMAC-SHA256 trocada entre Apex (SfKitSigner) e PHP. FONTE ÚNICA DA VERDADE do formato.
 *
 * String assinada (campos separados por "\n", sem "\n" no final):
 *
 *   timestamp   segundos Unix (UTC)
 *   userId      Id do usuário Salesforce ("" se não houver)
 *   orgId       Id da org
 *   METHOD      GET, POST...
 *   path        ex.: /orders/123   (exatamente como enviado, sem query)
 *   query       ex.: status=open&page=2   (sem "?", "" se não houver)
 *   body        corpo cru ("" se não houver)
 *
 * Assinatura = base64( HMAC_SHA256(secret, string) ).  Headers enviados pelo Apex:
 *   X-SfKit-Timestamp, X-SfKit-Signature, X-SfKit-User, X-SfKit-Org, X-SfKit-Request-Id
 */
final class Signature
{
    public static function canonical(string $timestamp, string $userId, string $orgId, string $method, string $path, string $query, string $body): string
    {
        return implode("\n", [$timestamp, $userId, $orgId, strtoupper($method), $path, $query, $body]);
    }

    public static function sign(string $secret, string $canonical): string
    {
        return base64_encode(hash_hmac('sha256', $canonical, $secret, true));
    }

    public static function forRequest(string $secret, Request $r): string
    {
        return self::sign($secret, self::canonical(
            (string) $r->header('x-sfkit-timestamp', ''),
            (string) $r->header('x-sfkit-user', ''),
            (string) $r->header('x-sfkit-org', ''),
            $r->method,
            $r->path,
            $r->rawQuery,
            $r->body,
        ));
    }
}
