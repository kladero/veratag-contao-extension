<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use stdClass;
use VeraTag\Contao\Domain\DisclosureLanguageMode;
use VeraTag\Contao\Domain\LanguageSettings;
use VeraTag\Contao\Domain\PushCommand;
use VeraTag\Contao\Domain\PushInstruction;
use VeraTag\Contao\Domain\RendererFileName;
use VeraTag\Contao\Domain\SupportedLanguage;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Repository\SettingsRepository;

final readonly class PushInstructionApplier
{
    public function __construct(
        private Connection $db,
        private SettingsRepository $settings,
        private ResetService $reset,
        private ContentIssueReconciler $issues
    ) {
    }

    public function apply(PushCommand $command, string $origin): ?string
    {
        $data = $command->data;
        if ($command->instruction === PushInstruction::ChannelDelete) {
            $this->reset->resetLocal($origin);
            return null;
        }
        return $this->db->transactional(function () use ($command, $data): ?string {
            $this->upsertBundledDictionaries($data);
            $result = match ($command->instruction) {
                PushInstruction::ChannelUpsert => $this->channelUpsert($data),
                PushInstruction::ConfigurationUpsert => $this->configurationUpsert($data),
                PushInstruction::ConfigurationDelete => $this->removeRef('tl_veratag_configuration', $this->required($data, 'configurationRef')),
                PushInstruction::PlacementUpsert => $this->placementUpsert($data),
                PushInstruction::PlacementDelete => $this->removeRef('tl_veratag_placement', $this->required($data, 'placementRef')),
                PushInstruction::TextTemplateUpsert => $this->textTemplateUpsert($data),
                PushInstruction::TextTemplateDelete => $this->removeRef('tl_veratag_text_template', $this->required($data, 'textTemplateRef')),
                PushInstruction::WebContentUpsert => $this->contentUpsert($data),
                PushInstruction::WebContentDelete => $this->contentDelete($data),
                PushInstruction::ChannelDelete => throw new \LogicException('Channel deletion cannot run inside incremental transaction.'),
            };
            $this->reconcileRendererRequirements();
            $this->issues->reconcileAll();
            return $result;
        });
    }

    private function channelUpsert(stdClass $data): ?string
    {
        $channel = $this->settings->value('channel');
        $displayName = $channel?->displayName ?? '';
        if (!is_string($displayName)) {
            throw new InvalidPayload('Stored channel display name is not a string.');
        }
        if (property_exists($data, 'displayName')) {
            if (!is_string($data->displayName)) {
                throw new InvalidPayload('Push displayName must be a string.');
            }
            $displayName = trim($data->displayName);
        }
        $details = (object) ['displayName' => $displayName,
            'paths' => $channel !== null && isset($channel->paths) && $channel->paths instanceof stdClass ? $channel->paths : new stdClass(),
            'pushApiStatus' => $channel?->pushApiStatus ?? null];
        $this->settings->saveValue('channel', $details);
        if (
            isset($data->visitorPreferredDisclosureLanguageMode, $data->visitorFallbackDisclosureLanguageBcp47)
            && is_string($data->visitorPreferredDisclosureLanguageMode)
            && is_string($data->visitorFallbackDisclosureLanguageBcp47)
        ) {
            $mode = DisclosureLanguageMode::tryFrom($data->visitorPreferredDisclosureLanguageMode);
            $language = SupportedLanguage::tryFrom($data->visitorFallbackDisclosureLanguageBcp47);
            if ($mode === null || $language === null) {
                throw new InvalidPayload('Channel update provided an unsupported disclosure language.');
            }
            $this->settings->updateLanguage(new LanguageSettings($mode, $language, true));
        }
        return null;
    }

    private function configurationUpsert(stdClass $data): string
    {
        $ref = $this->required($data, 'configurationRef');
        $this->upsertConfiguration($ref, $this->object($data, 'configuration'));
        return $ref;
    }

    private function placementUpsert(stdClass $data): string
    {
        $ref = $this->required($data, 'placementRef');
        $this->upsertPlacement($ref, $this->object($data, 'placement'));
        return $ref;
    }

    private function textTemplateUpsert(stdClass $data): string
    {
        $ref = $this->required($data, 'textTemplateRef');
        $this->upsertTemplate($ref, $this->object($data, 'textTemplate'));
        return $ref;
    }

    private function contentUpsert(stdClass $data): string
    {
        $url = $this->required($data, 'pageUrl');
        $urlParts = parse_url($url);
        if (
            !is_array($urlParts) || !isset($urlParts['scheme'], $urlParts['host'])
            || !in_array(strtolower($urlParts['scheme']), ['http', 'https'], true)
            || !is_string($urlParts['host']) || $urlParts['host'] === ''
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1
        ) {
            throw new InvalidPayload('Push pageUrl must be an absolute HTTP(S) URL.');
        }
        $entry = $this->object($data, 'content');
        $contentId = $this->required($entry, 'contentId');
        $hash = hash('sha256', $url);
        $page = $this->db->fetchAssociative('SELECT id, page_url FROM tl_veratag_page WHERE page_url_hash = ?', [$hash]);
        if ($page !== false && $page['page_url'] !== $url) {
            throw new InvalidPayload('Page URL hash collision.');
        }
        if ($page === false) {
            $this->db->insert('tl_veratag_page', ['page_url' => $url, 'page_url_hash' => $hash, 'batch_id' => null]);
            $pageId = (int) $this->db->lastInsertId();
        } else {
            $pageId = (int) $page['id'];
        }
        $contentHash = hash('sha256', $contentId);
        $existing = $this->db->fetchAssociative('SELECT id, content_id FROM tl_veratag_content WHERE page_id = ? AND content_id_hash = ?', [$pageId, $contentHash]);
        if ($existing !== false && $existing['content_id'] !== $contentId) {
            throw new InvalidPayload('Content identity hash collision.');
        }
        $dataToSave = [
            'page_id' => $pageId, 'content_id' => $contentId, 'content_id_hash' => $contentHash,
            'content_type' => $this->required($entry, 'contentType'), 'html_tag' => $this->required($entry, 'contentHtmlTag'),
            'display_json' => json_encode($entry->contentDisplay ?? null, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'should_disclose' => $this->nullableBoolean($entry, 'shouldBeDisclosed'),
            'disclosure_type' => $this->nullableString($entry, 'disclosureType'),
            'configuration_ref' => $this->nullableString($entry, 'configurationRef'),
        ];
        if ($existing === false) {
            $this->db->insert('tl_veratag_content', $dataToSave, ['should_disclose' => Types::BOOLEAN]);
            $id = (int) $this->db->lastInsertId();
        } else {
            $id = (int) $existing['id'];
            $this->db->update('tl_veratag_content', $dataToSave, ['id' => $id], ['should_disclose' => Types::BOOLEAN]);
            $this->db->delete('tl_veratag_content_issue', ['content_id' => $id]);
        }
        if (property_exists($entry, 'issues') && !is_array($entry->issues)) {
            throw new InvalidPayload('Content issues must be a JSON list.');
        }
        foreach ($entry->issues ?? [] as $issue) {
            if (!$issue instanceof stdClass) {
                throw new InvalidPayload('Content issue must be an object.');
            }
            $this->db->insert('tl_veratag_content_issue', [
                'content_id' => $id, 'source_issue_id' => $this->nullableInteger($issue, 'id'),
                'reason' => $this->required($issue, 'reason'),
                'impact' => $this->required($issue, 'impact'), 'message' => $this->required($issue, 'message'),
                'detected_at' => $this->issues->databaseTimestamp($this->nullableString($issue, 'detectedAt')),
            ]);
        }
        return $contentId;
    }

    private function contentDelete(stdClass $data): string
    {
        $url = $this->required($data, 'pageUrl');
        $id = $this->required($data, 'contentId');
        $row = $this->db->fetchAssociative('SELECT c.id, c.content_id, p.page_url FROM tl_veratag_content c
          JOIN tl_veratag_page p ON p.id = c.page_id
          WHERE p.page_url_hash = ? AND c.content_id_hash = ?', [hash('sha256', $url), hash('sha256', $id)]);
        if ($row !== false) {
            if ($row['page_url'] !== $url || $row['content_id'] !== $id) {
                throw new InvalidPayload('Content identity hash collision.');
            }
            $contentRowId = (int) $row['id'];
            $this->db->delete('tl_veratag_content_issue', ['content_id' => $contentRowId]);
            $this->db->delete('tl_veratag_content', ['id' => $contentRowId]);
        }
        return $id;
    }

    private function upsertBundledDictionaries(stdClass $data): void
    {
        foreach (['textTemplates' => 'template', 'placements' => 'placement', 'configurations' => 'configuration'] as $member => $kind) {
            if (!property_exists($data, $member)) {
                continue;
            }
            $dictionary = $this->object($data, $member);
            foreach (get_object_vars($dictionary) as $ref => $entry) {
                if (!$entry instanceof stdClass) {
                    throw new InvalidPayload('Bundled dictionary entries must be objects.');
                }
                match ($kind) {
                    'template' => $this->upsertTemplate($ref, $entry),
                    'placement' => $this->upsertPlacement($ref, $entry),
                    'configuration' => $this->upsertConfiguration($ref, $entry),
                };
            }
        }
    }

    private function upsertConfiguration(string $ref, stdClass $entry): void
    {
        $this->saveDictionary('tl_veratag_configuration', $ref, [
            'name' => $this->required($entry, 'name'),
            'placement_refs_json' => $this->jsonField($entry, 'placementRefs'),
            'slots_json' => $this->jsonField($entry, 'slots'),
            'issues_json' => $this->jsonField($entry, 'issues'),
        ]);
    }

    private function upsertPlacement(string $ref, stdClass $entry): void
    {
        $schema = $this->object($entry, 'schema');
        $render = $this->object($entry, 'renderScript');
        $file = $this->required($render, 'fileName');
        $version = $this->required($render, 'scriptReleaseVersion');
        if (!RendererFileName::isValid($file)) {
            throw new InvalidPayload('Render filename must be a safe JavaScript basename.');
        }
        $this->saveDictionary('tl_veratag_placement', $ref, [
            'name' => $this->required($entry, 'name'),
            'schema_name' => $this->required($schema, 'schemaName'),
            'schema_version' => $this->required($schema, 'schemaVersion'),
            'params_json' => $this->jsonField($entry, 'rawParams'),
            'slot_bindings_json' => $this->jsonField($entry, 'slotBindings'),
            'render_file' => $file, 'render_version' => $version,
            'issues_json' => $this->jsonField($entry, 'issues'),
        ]);
    }

    /** Rebuilds the required renderer index after each committed dictionary change. */
    private function reconcileRendererRequirements(): void
    {
        $required = [];
        foreach ($this->db->fetchAllAssociative('SELECT render_file, render_version FROM tl_veratag_placement') as $placement) {
            $file = $placement['render_file'] ?? null;
            $version = $placement['render_version'] ?? null;
            if (
                !is_string($file) || !RendererFileName::isValid($file)
                || !is_string($version) || $version === '' || strlen($version) > 64
            ) {
                throw new InvalidPayload('Stored placement requires an invalid renderer.');
            }
            if (isset($required[$file]) && $required[$file] !== $version) {
                throw new InvalidPayload('Two placements require incompatible versions of the same renderer.');
            }
            $required[$file] = $version;
        }
        foreach ($this->db->fetchAllAssociative('SELECT file_name, required_version FROM tl_veratag_renderer') as $row) {
            $file = $row['file_name'] ?? null;
            if (!is_string($file)) {
                throw new InvalidPayload('Stored renderer identifier is invalid.');
            }
            if (!isset($required[$file])) {
                $this->db->delete('tl_veratag_renderer_status', ['file_name' => $file]);
                $this->db->delete('tl_veratag_renderer', ['file_name' => $file]);
                continue;
            }
            if ($row['required_version'] !== $required[$file]) {
                $this->db->update('tl_veratag_renderer', ['required_version' => $required[$file]], ['file_name' => $file]);
            }
            unset($required[$file]);
        }
        foreach ($required as $file => $version) {
            $this->db->insert('tl_veratag_renderer', [
                'file_name' => $file, 'required_version' => $version,
                'cached_version' => null, 'relative_path' => null, 'size_bytes' => null,
                'sha256' => null, 'modified_at' => null,
            ]);
        }
    }

    private function upsertTemplate(string $ref, stdClass $entry): void
    {
        $this->saveDictionary('tl_veratag_text_template', $ref, [
            'name' => $this->required($entry, 'name'),
            'texts_json' => $this->jsonField($entry, 'texts'),
            'issues_json' => $this->jsonField($entry, 'issues'),
        ]);
    }

    /** @param array<string, int|string|null> $values */
    private function saveDictionary(string $table, string $ref, array $values): void
    {
        if ($ref === '' || strlen($ref) > 255) {
            throw new InvalidPayload('Dictionary reference is invalid or exceeds 255 bytes.');
        }
        $found = $this->db->fetchOne('SELECT ref FROM ' . $table . ' WHERE ref = ?', [$ref]);
        if ($found === false) {
            $this->db->insert($table, ['ref' => $ref] + $values);
        } else {
            $this->db->update($table, $values, ['ref' => $ref]);
        }
    }

    private function removeRef(string $table, string $ref): string
    {
        $this->db->delete($table, ['ref' => $ref]);
        return $ref;
    }

    private function required(stdClass $object, string $field): string
    {
        $value = $object->{$field} ?? null;
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidPayload('Required push field missing: ' . $field);
        }
        return trim($value);
    }

    private function object(stdClass $object, string $field): stdClass
    {
        $value = $object->{$field} ?? null;
        if (!$value instanceof stdClass) {
            throw new InvalidPayload('Push field must be a JSON object: ' . $field);
        }
        return $value;
    }

    private function jsonField(stdClass $object, string $field): string
    {
        if (!property_exists($object, $field)) {
            throw new InvalidPayload('Required JSON member is missing: ' . $field);
        }
        return json_encode($object->{$field}, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function nullableString(stdClass $object, string $field): ?string
    {
        $value = $object->{$field} ?? null;
        if ($value !== null && !is_string($value)) {
            throw new InvalidPayload('Invalid nullable string: ' . $field);
        }
        return $value;
    }

    private function nullableInteger(stdClass $object, string $field): ?int
    {
        $value = $object->{$field} ?? null;
        if ($value !== null && !is_int($value)) {
            throw new InvalidPayload('Invalid nullable integer: ' . $field);
        }
        return $value;
    }

    private function nullableBoolean(stdClass $object, string $field): ?bool
    {
        $value = $object->{$field} ?? null;
        if ($value !== null && !is_bool($value)) {
            throw new InvalidPayload('Invalid nullable boolean: ' . $field);
        }
        return $value;
    }
}
