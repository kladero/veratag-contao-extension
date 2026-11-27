<?php

declare(strict_types=1);

namespace VeraTag\Contao\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use stdClass;
use VeraTag\Contao\Decoder\JsonDecoder;
use VeraTag\Contao\Domain\DisclosureLanguageMode;
use VeraTag\Contao\Domain\LanguageSettings;
use VeraTag\Contao\Domain\SecretString;
use VeraTag\Contao\Domain\SupportedLanguage;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Security\EncryptedSecretStore;

final readonly class SettingsRepository
{
    public function __construct(private Connection $db, private EncryptedSecretStore $secrets, private JsonDecoder $json)
    {
    }

    public function pullKey(): ?SecretString
    {
        $encrypted = $this->db->fetchOne('SELECT encrypted_value FROM tl_veratag_settings WHERE setting_key = ?', ['pull_key']);
        if ($encrypted === false) {
            return null;
        }
        if (!is_string($encrypted)) {
            throw new InvalidPayload('Stored pull credential has invalid storage type.');
        }
        return $this->secrets->decrypt($encrypted);
    }

    /** The development fixture channel never requires a remote credential. */
    public function keyForBackend(): ?SecretString
    {
        $key = $this->pullKey();
        if ($key !== null) {
            return $key;
        }
        return null;
    }

    public function pushSecret(): ?SecretString
    {
        $encrypted = $this->db->fetchOne('SELECT encrypted_value FROM tl_veratag_settings WHERE setting_key = ?', ['push_secret']);
        if ($encrypted === false) {
            return null;
        }
        if (!is_string($encrypted)) {
            throw new InvalidPayload('Stored push credential has invalid storage type.');
        }
        return $this->secrets->decrypt($encrypted);
    }

    public function savePullKey(SecretString $key): void
    {
        $this->write('pull_key', null, $this->secrets->encrypt($key));
    }

    public function clearPullKey(): void
    {
        $this->db->delete('tl_veratag_settings', ['setting_key' => 'pull_key']);
    }

    public function clearPushSecret(): void
    {
        $this->db->delete('tl_veratag_settings', ['setting_key' => 'push_secret']);
    }

    public function savePushSecret(SecretString $key): void
    {
        $this->write('push_secret', null, $this->secrets->encrypt($key));
    }

    public function value(string $name): ?stdClass
    {
        $json = $this->db->fetchOne('SELECT value_json FROM tl_veratag_settings WHERE setting_key = ?', [$name]);
        if ($json === false) {
            return null;
        }
        if (!is_string($json)) {
            throw new InvalidPayload('Stored value has invalid storage type: ' . $name);
        }
        return $this->json->parseObject($json);
    }

    public function saveValue(string $name, stdClass $value): void
    {
        $this->write($name, $this->json->encodeObject($value), null);
    }

    public function language(): ?LanguageSettings
    {
        $value = $this->value('language');
        if ($value === null) {
            return null;
        }
        if (
            !isset($value->preferredMode, $value->fallbackLanguageBcp47) || !is_string($value->preferredMode)
            || !is_string($value->fallbackLanguageBcp47) || !isset($value->hasBeenSynced) || !is_bool($value->hasBeenSynced)
        ) {
            throw new InvalidPayload('Stored language settings are invalid.');
        }
        $mode = DisclosureLanguageMode::tryFrom($value->preferredMode);
        $fallback = SupportedLanguage::tryFrom($value->fallbackLanguageBcp47);
        if ($mode === null || $fallback === null) {
            throw new InvalidPayload('Stored language mode or fallback is unsupported.');
        }
        return new LanguageSettings($mode, $fallback, $value->hasBeenSynced);
    }

    public function updateLanguage(LanguageSettings $settings): void
    {
        $this->saveValue('language', (object) [
            'preferredMode' => $settings->preferredMode->value,
            'fallbackLanguageBcp47' => $settings->fallbackLanguageBcp47->value,
            'hasBeenSynced' => $settings->hasBeenSynced,
        ]);
    }

    public function nextPullDue(): ?DateTimeImmutable
    {
        $value = $this->value('next_pull_due');
        if ($value === null) {
            return null;
        }
        if (!isset($value->utc) || !is_string($value->utc)) {
            throw new InvalidPayload('Stored next-pull timestamp is malformed.');
        }
        return new DateTimeImmutable($value->utc, new DateTimeZone('UTC'));
    }

    public function recordNextPullDue(DateTimeImmutable $due): void
    {
        $this->saveValue('next_pull_due', (object) ['utc' => $due->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z')]);
    }

    public function enabledPush(): bool
    {
        $value = $this->value('push_enabled');
        if ($value === null) {
            return false;
        }
        if (!isset($value->enabled) || !is_bool($value->enabled)) {
            throw new InvalidPayload('Stored push flag is invalid.');
        }
        return $value->enabled;
    }

    public function setPushEnabled(bool $enabled): void
    {
        $this->saveValue('push_enabled', (object) ['enabled' => $enabled]);
    }

    public function reset(): void
    {
        $this->db->executeStatement('DELETE FROM tl_veratag_settings');
    }

    private function write(string $key, ?string $json, ?string $encrypted): void
    {
        $this->db->executeStatement('DELETE FROM tl_veratag_settings WHERE setting_key = ?', [$key]);
        $this->db->insert('tl_veratag_settings', [
            'setting_key' => $key,
            'value_json' => $json,
            'encrypted_value' => $encrypted,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
}
