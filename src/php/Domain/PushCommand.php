<?php

declare(strict_types=1);

namespace VeraTag\Contao\Domain;

final readonly class PushCommand
{
    public function __construct(public PushInstruction $instruction, public \stdClass $data)
    {
    }
}
