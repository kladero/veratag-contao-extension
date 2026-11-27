<?php

declare(strict_types=1);

namespace VeraTag\Contao\Exception;

use InvalidArgumentException;

final class UnsupportedPushInstruction extends InvalidArgumentException
{
    public function __construct(public readonly string $instruction)
    {
        parent::__construct('Unsupported push instruction: ' . $instruction . '.', 400);
    }
}
