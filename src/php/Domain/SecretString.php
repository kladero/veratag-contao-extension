<?php

declare(strict_types=1);

namespace VeraTag\Contao\Domain;

use VeraTag\Contao\Exception\InvalidPayload;

final readonly class SecretString
{
    public function __construct(private string $value)
    {
        if (trim($value) === '') {
            throw new InvalidPayload('A nonempty credential is required.');
        }
    }

    public function exposeForOutboundAuthentication(): string
    {
        return $this->value;
    }
}
