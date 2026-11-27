<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use VeraTag\Contao\Exception\InvalidPayload;

final readonly class HostSetupService
{
    public function __construct(private RendererDirectory $renderers, private VerificationFileStorage $verification)
    {
    }

    /** @return array{title:string,checks:list<array{id:string,label:string,state:string,detail:string}>,actionLabel:string,actionRequired:bool} */
    public function status(): array
    {
        $encryptionKey = getenv('VERATAG_ENCRYPTION_KEY');
        $hasEncryption = is_string($encryptionKey) && is_string(base64_decode($encryptionKey, true))
            && strlen((string) base64_decode($encryptionKey, true)) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES;
        $checks = [
            $this->check(
                'encryption',
                'Deployment encryption key',
                $hasEncryption,
                $hasEncryption ? 'A 32-byte encryption key is configured.' : 'Set VERATAG_ENCRYPTION_KEY to a secret base64-encoded 32-byte value.'
            ),
        ];
        $verificationDirectory = $this->verification->wellKnownDirectory(false);
        $verificationReady = is_dir($verificationDirectory) && is_writable($verificationDirectory);
        $checks[] = $this->check(
            'verification-directory',
            'Public verification directory',
            $verificationReady,
            $verificationReady
                ? 'The public/.well-known directory exists and is writable.'
                : 'The public/.well-known directory must be writable by the Contao process.'
        );
        $rendererReady = $this->renderers->isReady();
        $checks[] = $this->check(
            'renderer-directory',
            'Render-script storage',
            $rendererReady,
            $rendererReady
                ? 'The public/veratag/render-scripts directory exists and is writable.'
                : 'Create a writable real directory at public/veratag/render-scripts.'
        );
        return ['title' => 'Contao host setup', 'checks' => $checks, 'actionLabel' => 'Prepare writable directories',
            'actionRequired' => in_array('action_required', array_column($checks, 'state'), true)];
    }

    /** @return array{title:string,checks:list<array{id:string,label:string,state:string,detail:string}>,actionLabel:string,actionRequired:bool} */
    public function prepare(): array
    {
        $this->verification->wellKnownDirectory(true);
        $this->renderers->ensure();
        return $this->status();
    }

    /** @return array{id:string,label:string,state:string,detail:string} */
    private function check(string $id, string $label, bool $ok, string $detail): array
    {
        return ['id' => $id, 'label' => $label, 'state' => $ok ? 'ok' : 'action_required', 'detail' => $detail];
    }
}
