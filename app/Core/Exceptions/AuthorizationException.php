<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

class AuthorizationException extends \RuntimeException
{
    public function __construct(string $message = 'Unauthorized.', int $code = 403, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
