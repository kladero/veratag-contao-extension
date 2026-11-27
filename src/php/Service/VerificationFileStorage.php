<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use VeraTag\Contao\Exception\InvalidPayload;

final readonly class VerificationFileStorage
{
    public function __construct(private string $publicDirectory)
    {
    }

    /** @return array{exists:bool,token:string,url:string} */
    public function getState(string $siteOrigin): array
    {
        $paths = $this->files();
        if (count($paths) > 1) {
            throw new InvalidPayload('Several verification files were found; remove the conflicting files manually.');
        }
        if ($paths === []) {
            return ['exists' => false, 'token' => '', 'url' => ''];
        }
        $name = basename($paths[0]);
        $token = substr($name, strlen('veratag-verify-'), -strlen('.txt'));
        $body = file_get_contents($paths[0]);
        if ($body !== $token) {
            throw new InvalidPayload('Existing verification file does not contain the filename token.');
        }
        return ['exists' => true, 'token' => $token, 'url' => rtrim($siteOrigin, '/') . '/.well-known/' . $name];
    }

    public function configure(string $token, string $siteOrigin): array
    {
        $token = trim($token);
        if ($token === '' || preg_match('/^[A-Za-z0-9_-]+$/D', $token) !== 1) {
            throw new InvalidPayload('verificationFileToken must contain only letters, numbers, underscores or dashes.');
        }
        $state = $this->getState($siteOrigin);
        if ($state['exists'] && $state['token'] !== $token) {
            throw new InvalidPayload('Remove the existing verification file before configuring a new token.', 409);
        }
        $directory = $this->wellKnownDirectory(true);
        $path = $directory . '/veratag-verify-' . $token . '.txt';
        $this->writeAtomically($directory, $path, $token);
        return $this->getState($siteOrigin);
    }

    public function remove(string $siteOrigin): array
    {
        foreach ($this->files() as $path) {
            if (!is_file($path) || is_link($path) || !unlink($path)) {
                throw new InvalidPayload('Unable to delete verification file securely.');
            }
        }
        return $this->getState($siteOrigin);
    }

    public function wellKnownDirectory(bool $create): string
    {
        $parent = realpath($this->publicDirectory);
        if ($parent === false || !is_dir($parent)) {
            throw new InvalidPayload('Contao public document root is missing.');
        }
        $directory = $parent . '/.well-known';
        if ($create && !is_dir($directory) && !mkdir($directory, 0755) && !is_dir($directory)) {
            throw new InvalidPayload('Unable to create the verification directory.');
        }
        if (file_exists($directory) || is_link($directory)) {
            if (is_link($directory) || !is_dir($directory) || realpath($directory) !== $directory) {
                throw new InvalidPayload('Verification directory must be a real directory inside the Contao document root.');
            }
        }
        return $directory;
    }

    /** @return list<string> */
    private function files(): array
    {
        $directory = $this->wellKnownDirectory(false);
        if (!is_dir($directory)) {
            return [];
        }
        $names = scandir($directory);
        if (!is_array($names)) {
            throw new InvalidPayload('Cannot inspect verification directory.');
        }
        $paths = [];
        foreach ($names as $name) {
            if (preg_match('/^veratag-verify-[A-Za-z0-9_-]+\.txt$/D', $name) === 1) {
                $path = $directory . '/' . $name;
                if (is_link($path) || !is_file($path)) {
                    throw new InvalidPayload('Verification path is not a regular file.');
                }
                $paths[] = $path;
            }
        }
        sort($paths, SORT_STRING);
        return $paths;
    }

    private function writeAtomically(string $directory, string $target, string $content): void
    {
        $temporary = tempnam($directory, '.veratag-');
        if ($temporary === false) {
            throw new InvalidPayload('Unable to reserve verification file.');
        }
        try {
            if (
                file_put_contents($temporary, $content, LOCK_EX) !== strlen($content)
                || !chmod($temporary, 0644) || !rename($temporary, $target)
            ) {
                throw new InvalidPayload('Unable to publish the verification file atomically.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
