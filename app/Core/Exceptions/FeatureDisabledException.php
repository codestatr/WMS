<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

class FeatureDisabledException extends \RuntimeException
{
    public function __construct(string $message = 'Feature is not enabled.', int $code = 404, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
