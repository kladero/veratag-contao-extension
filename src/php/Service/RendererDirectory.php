<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use VeraTag\Contao\Exception\InvalidPayload;

/** The public folder holding the locally served renderers: public/veratag/render-scripts. */
final readonly class RendererDirectory
{
    public function __construct(private string $publicDirectory)
    {
    }

    public function path(): string
    {
        $public = realpath($this->publicDirectory);
        if ($public === false || !is_dir($public)) {
            throw new InvalidPayload('Contao public directory is missing.');
        }
        return $public . '/veratag/render-scripts';
    }

    public function isReady(): bool
    {
        $path = $this->path();
        return is_dir($path) && realpath($path) === $path && is_writable($path);
    }

    /** Creates the folder when it is missing and returns it; links are refused. */
    public function ensure(): string
    {
        $path = $this->path();
        foreach ([dirname($path), $path] as $directory) {
            if (!is_dir($directory) && !mkdir($directory, 0755) && !is_dir($directory)) {
                throw new InvalidPayload('Cannot create static asset directory: ' . basename($directory));
            }
            if (is_link($directory)) {
                throw new InvalidPayload('The static asset location must be a real directory.');
            }
        }
        if (!$this->isReady()) {
            throw new InvalidPayload('Local renderer directory is not writable.');
        }
        return $path;
    }
}
