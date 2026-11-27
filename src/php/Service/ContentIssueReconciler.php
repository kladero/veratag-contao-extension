<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use stdClass;
use VeraTag\Contao\Decoder\JsonDecoder;
use VeraTag\Contao\Exception\InvalidPayload;

/** Rebuilds the content, configuration, placement and template issue tiers. */
final readonly class ContentIssueReconciler
{
    public function __construct(private Connection $db, private JsonDecoder $json)
    {
    }

    public function reconcileAll(): void
    {
        foreach ($this->db->fetchAllAssociative('SELECT id, configuration_ref FROM tl_veratag_content') as $content) {
            if (!is_int($content['id']) && !ctype_digit((string) $content['id'])) {
                throw new InvalidPayload('Stored content identifier is invalid.');
            }
            $id = (int) $content['id'];
            $configurationRef = $content['configuration_ref'];
            if ($configurationRef !== null && !is_string($configurationRef)) {
                throw new InvalidPayload('Stored configuration reference is invalid.');
            }
            $own = [];
            foreach (
                $this->db->fetchAllAssociative('SELECT source_issue_id, reason, impact, message, detected_at
                FROM tl_veratag_content_issue WHERE content_id = ? ORDER BY id', [$id]) as $issue
            ) {
                if (is_string($issue['reason']) && str_starts_with($issue['reason'], 'web-content-disclosure-')) {
                    $own[] = $issue;
                }
            }
            $this->db->delete('tl_veratag_content_issue', ['content_id' => $id]);
            foreach ($own as $issue) {
                $this->db->insert('tl_veratag_content_issue', ['content_id' => $id] + $issue);
            }
            if ($configurationRef === null || $configurationRef === '') {
                continue;
            }
            $configuration = $this->db->fetchAssociative('SELECT * FROM tl_veratag_configuration WHERE ref = ?', [$configurationRef]);
            if ($configuration === false) {
                continue;
            }
            $this->writeIssues($id, $configuration['issues_json']);
            foreach ($this->references($configuration['placement_refs_json']) as $ref) {
                $placement = $this->db->fetchAssociative('SELECT issues_json FROM tl_veratag_placement WHERE ref = ?', [$ref]);
                if ($placement !== false) {
                    $this->writeIssues($id, $placement['issues_json']);
                }
            }
            $slots = $this->requireJsonObject($configuration['slots_json']);
            $templateRefs = [];
            foreach (get_object_vars($slots) as $values) {
                if (!$values instanceof stdClass) {
                    throw new InvalidPayload('Stored configuration slot map must be an object.');
                }
                foreach (get_object_vars($values) as $value) {
                    if (!$value instanceof stdClass) {
                        throw new InvalidPayload('Stored slot value must be an object.');
                    }
                    $template = $value->templateRef ?? null;
                    if ($template !== null) {
                        if (!is_string($template)) {
                            throw new InvalidPayload('Stored template reference must be a string.');
                        }
                        $templateRefs[$template] = true;
                    }
                }
            }
            foreach (array_keys($templateRefs) as $ref) {
                $template = $this->db->fetchAssociative('SELECT issues_json FROM tl_veratag_text_template WHERE ref = ?', [$ref]);
                if ($template !== false) {
                    $this->writeIssues($id, $template['issues_json']);
                }
            }
        }
    }

    /** Converts a source ISO-8601 value to the database DATETIME format. */
    public function databaseTimestamp(?string $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }
        // Only accept an absolute ISO-8601 instant; relative date phrases are not part of the protocol.
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $timestamp) !== 1) {
            throw new InvalidPayload('Issue detectedAt must be an absolute ISO-8601 timestamp.');
        }
        try {
            return (new DateTimeImmutable($timestamp))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (\Exception $failure) {
            throw new InvalidPayload('An issue detection timestamp is invalid.');
        }
    }

    /** DBAL JSON values are untyped at the storage boundary. @return list<string> */
    private function references(mixed $json): array
    {
        if (!is_string($json)) {
            throw new InvalidPayload('Stored placement references must be JSON.');
        }
        $refs = $this->json->parseArray($json);
        foreach ($refs as $ref) {
            if (!is_string($ref)) {
                throw new InvalidPayload('Stored placement reference must be a string.');
            }
        }
        return $refs;
    }

    /** DBAL JSON values are untyped at the storage boundary. */
    private function requireJsonObject(mixed $value): stdClass
    {
        if (!is_string($value)) {
            throw new InvalidPayload('Stored configuration slot value must be JSON.');
        }
        return $this->json->parseObject($value);
    }

    /** DBAL JSON values are untyped at the storage boundary. */
    private function writeIssues(int $contentId, mixed $json): void
    {
        if (!is_string($json)) {
            throw new InvalidPayload('Stored issues must be JSON.');
        }
        foreach ($this->json->parseArray($json) as $issue) {
            if (
                !$issue instanceof stdClass || !isset($issue->reason, $issue->impact, $issue->message)
                || !is_string($issue->reason) || !is_string($issue->impact) || !is_string($issue->message)
            ) {
                throw new InvalidPayload('Stored dictionary issue must contain valid text fields.');
            }
            $detected = $issue->detectedAt ?? null;
            if ($detected !== null && !is_string($detected)) {
                throw new InvalidPayload('Issue detectedAt must be a timestamp or null.');
            }
            $this->db->insert('tl_veratag_content_issue', [
                'content_id' => $contentId, 'source_issue_id' => null,
                'reason' => $issue->reason, 'impact' => $issue->impact,
                'message' => $issue->message, 'detected_at' => $this->databaseTimestamp($detected),
            ]);
        }
    }
}
