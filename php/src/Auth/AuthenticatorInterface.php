<?php

declare(strict_types=1);

namespace SfKit\Auth;

interface AuthenticatorInterface
{
    public function authenticate(): Token;

    /** Identificador estável (sem segredos) usado como chave de cache. */
    public function identity(): string;
}
