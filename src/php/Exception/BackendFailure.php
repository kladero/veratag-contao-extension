<?php

declare(strict_types=1);

namespace VeraTag\Contao\Exception;

use RuntimeException;

final class BackendFailure extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 0,
        public readonly ?string $backendStatus = null,
        public readonly ?string $backendMessage = null
    ) {
        parent::__construct($message);
    }
}
