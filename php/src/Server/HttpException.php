<?php

declare(strict_types=1);

namespace SfKit\Server;

/**
 * Lance dentro de qualquer rota para devolver um erro HTTP padronizado ao Salesforce/LWC.
 *
 *   throw new HttpException(404, 'Pedido não encontrado', 'ORDER_NOT_FOUND');
 *
 * Resposta gerada: {"error":{"code":"ORDER_NOT_FOUND","message":"Pedido não encontrado"}}
 * O Apex (SfKitGateway) repassa `message` e `code` para o LWC.
 */
final class HttpException extends \RuntimeException
{
    /** @param array<string,mixed> $details informações extras (ex.: erros por campo) */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly string $errorCode = 'ERROR',
        public readonly array $details = [],
    ) {
        parent::__construct($message, $status);
    }
}
