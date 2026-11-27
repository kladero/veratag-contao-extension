<?php

declare(strict_types=1);

namespace VeraTag\Contao\Security;

use VeraTag\Contao\Domain\SecretString;
use VeraTag\Contao\Exception\SecretUnavailable;

final readonly class EncryptedSecretStore
{
    private function key(): string
    {
        $encoded = getenv('VERATAG_ENCRYPTION_KEY');
        if (!is_string($encoded) || !preg_match('/^[A-Za-z0-9+\/=]+$/D', $encoded)) {
            throw new SecretUnavailable('VERATAG_ENCRYPTION_KEY must be a base64-encoded 32-byte secret.');
        }
        $key = base64_decode($encoded, true);
        if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new SecretUnavailable('VERATAG_ENCRYPTION_KEY must decode to exactly 32 bytes.');
        }
        return $key;
    }

    public function encrypt(SecretString $plaintext): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plaintext->exposeForOutboundAuthentication(), $nonce, $this->key()));
    }

    public function decrypt(string $ciphertext): SecretString
    {
        $binary = base64_decode($ciphertext, true);
        if (!is_string($binary) || strlen($binary) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new SecretUnavailable('Stored credential is malformed.');
        }
        $nonce = substr($binary, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $payload = substr($binary, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($payload, $nonce, $this->key());
        if (!is_string($plaintext)) {
            throw new SecretUnavailable('Credential authentication failed; verify the deployment encryption key.');
        }
        return new SecretString($plaintext);
    }
}
