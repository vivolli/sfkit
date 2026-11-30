<?php

declare(strict_types=1);

namespace SfKit\Webhook;

/**
 * Valida callouts vindos do Apex. Lado Apex:
 *   Blob sig = Crypto.generateMac('HmacSHA256', Blob.valueOf(body), Blob.valueOf(secret));
 *   req.setHeader('X-Signature', EncodingUtil.base64Encode(sig));
 */
final class SignatureVerifier
{
    public static function verify(string $payload, string $signatureBase64, string $secret): bool
    {
        $expected = base64_encode(hash_hmac('sha256', $payload, $secret, true));

        return hash_equals($expected, $signatureBase64);
    }

    /** Lê o corpo cru + header e devolve o JSON se a assinatura for válida. */
    public static function fromGlobals(string $secret, string $header = 'HTTP_X_SIGNATURE'): array
    {
        $body = (string) file_get_contents('php://input');
        if (!self::verify($body, $_SERVER[$header] ?? '', $secret)) {
            http_response_code(401);
            throw new \RuntimeException('Assinatura inválida.');
        }

        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }
}
