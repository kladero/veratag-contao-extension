<?php

declare(strict_types=1);

namespace VeraTag\Contao\Domain;

/** The one rule for renderer basenames: dot-separated safe segments ending in .js, such as renderer_v1.0.0.js. */
final readonly class RendererFileName
{
    private const string PATTERN = '/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\.js$/D';

    public static function isValid(string $name): bool
    {
        return preg_match(self::PATTERN, $name) === 1;
    }
}
