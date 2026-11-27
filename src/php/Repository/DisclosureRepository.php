<?php

declare(strict_types=1);

namespace VeraTag\Contao\Repository;

use Doctrine\DBAL\Types\Types;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use stdClass;
use VeraTag\Contao\Decoder\JsonDecoder;
use VeraTag\Contao\Domain\DisclosureSnapshot;
use VeraTag\Contao\Domain\RendererFileName;
use VeraTag\Contao\Exception\InvalidPayload;

final readonly class DisclosureRepository
{
    public function __construct(
        private Connection $db,
        private JsonDecoder $json,
        private \VeraTag\Contao\Service\ContentIssueReconciler $issues
    ) {
    }

    public function replaceSnapshot(DisclosureSnapshot $snapshot, DateTimeImmutable $at): int
    {
        return $this->db->transactional(function () use ($snapshot, $at): int {
            // Retain verified script metadata and last fetch results when an
            // unchanged renderer remains required by a new snapshot.
            $previousRenderers = [];
            foreach ($this->db->fetchAllAssociative('SELECT * FROM tl_veratag_renderer') as $existing) {
                if (!is_string($existing['file_name'])) {
                    throw new InvalidPayload('Stored renderer identity is invalid.');
                }
                $previousRenderers[$existing['file_name']] = $existing;
            }
            $previousStatuses = [];
            foreach ($this->db->fetchAllAssociative('SELECT * FROM tl_veratag_renderer_status') as $existing) {
                if (!is_string($existing['file_name'])) {
                    throw new InvalidPayload('Stored renderer status identity is invalid.');
                }
                $previousStatuses[$existing['file_name']] = $existing;
            }
            $this->clearContent();
            $this->db->insert('tl_veratag_pull_batch', [
                'fetched_at' => $at->format('Y-m-d H:i:s'),
                'registered_count' => array_sum(array_map(static fn (stdClass $p): int => count($p->content), $snapshot->pages)),
                'configured_count' => 0,
                'unconfigured_count' => 0,
                'status' => 'SUCCESS',
            ]);
            $batchId = (int) $this->db->lastInsertId();
            foreach (
                ['tl_veratag_configuration' => $snapshot->configurations, 'tl_veratag_placement' => $snapshot->placements,
                'tl_veratag_text_template' => $snapshot->textTemplates] as $table => $entries
            ) {
                foreach (get_object_vars($entries) as $ref => $entry) {
                    if (!$entry instanceof stdClass || !isset($entry->name) || !is_string($entry->name)) {
                        throw new InvalidPayload('Dictionary entry must be an object with name.');
                    }
                    if ($table === 'tl_veratag_configuration') {
                        $this->db->insert($table, ['ref' => $ref, 'name' => $entry->name,
                            'placement_refs_json' => json_encode($entry->placementRefs, JSON_THROW_ON_ERROR),
                            'slots_json' => json_encode($entry->slots, JSON_THROW_ON_ERROR),
                            'issues_json' => json_encode($entry->issues, JSON_THROW_ON_ERROR)]);
                    } elseif ($table === 'tl_veratag_placement') {
                        $this->db->insert($table, ['ref' => $ref, 'name' => $entry->name,
                            'schema_name' => $entry->schema->schemaName, 'schema_version' => $entry->schema->schemaVersion,
                            'params_json' => json_encode($entry->rawParams, JSON_THROW_ON_ERROR),
                            'slot_bindings_json' => json_encode($entry->slotBindings, JSON_THROW_ON_ERROR),
                            'render_file' => $entry->renderScript->fileName, 'render_version' => $entry->renderScript->scriptReleaseVersion,
                            'issues_json' => json_encode($entry->issues, JSON_THROW_ON_ERROR)]);
                    } else {
                        $this->db->insert($table, ['ref' => $ref, 'name' => $entry->name,
                            'texts_json' => json_encode($entry->texts, JSON_THROW_ON_ERROR),
                            'issues_json' => json_encode($entry->issues, JSON_THROW_ON_ERROR)]);
                    }
                }
            }
            foreach ($this->db->fetchAllAssociative('SELECT render_file, render_version FROM tl_veratag_placement') as $placement) {
                $file = $placement['render_file'];
                $version = $placement['render_version'];
                if (!is_string($file) || !is_string($version) || !RendererFileName::isValid($file)) {
                    throw new InvalidPayload('Required renderer must have a safe filename and version.');
                }
                $old = $this->db->fetchAssociative('SELECT required_version FROM tl_veratag_renderer WHERE file_name = ?', [$file]);
                if ($old !== false && $old['required_version'] !== $version) {
                    throw new InvalidPayload('One renderer file has conflicting required versions.');
                }
                if ($old === false) {
                    $previous = $previousRenderers[$file] ?? null;
                    $unchanged = is_array($previous) && $previous['required_version'] === $version;
                    $this->db->insert('tl_veratag_renderer', ['file_name' => $file,
                        'required_version' => $version,
                        'cached_version' => $unchanged ? $previous['cached_version'] : null,
                        'relative_path' => $unchanged ? $previous['relative_path'] : null,
                        'size_bytes' => $unchanged ? $previous['size_bytes'] : null,
                        'sha256' => $unchanged ? $previous['sha256'] : null,
                        'modified_at' => $unchanged ? $previous['modified_at'] : null]);
                    if ($unchanged && isset($previousStatuses[$file])) {
                        $this->db->insert('tl_veratag_renderer_status', $previousStatuses[$file]);
                    }
                }
            }
            foreach ($snapshot->pages as $page) {
                $hash = hash('sha256', $page->pageUrl);
                $this->db->insert('tl_veratag_page', ['page_url' => $page->pageUrl, 'page_url_hash' => $hash, 'batch_id' => $batchId]);
                $pageId = (int) $this->db->lastInsertId();
                foreach ($page->content as $item) {
                    $this->db->insert('tl_veratag_content', [
                        'page_id' => $pageId, 'content_id' => $item->contentId, 'content_id_hash' => hash('sha256', $item->contentId),
                        'content_type' => $item->contentType, 'html_tag' => $item->contentHtmlTag,
                        'display_json' => json_encode($item->contentDisplay, JSON_THROW_ON_ERROR),
                        'should_disclose' => $item->shouldBeDisclosed, 'disclosure_type' => $item->disclosureType,
                        'configuration_ref' => $item->configurationRef,
                    ], ['should_disclose' => Types::BOOLEAN]);
                    $contentId = (int) $this->db->lastInsertId();
                    foreach ($item->issues as $issue) {
                        if (!$issue instanceof stdClass || !isset($issue->reason, $issue->impact, $issue->message)) {
                            throw new InvalidPayload('Disclosure issue fields are malformed.');
                        }
                        $this->db->insert('tl_veratag_content_issue', [
                            'content_id' => $contentId, 'source_issue_id' => $issue->id ?? null,
                            'reason' => $issue->reason, 'impact' => $issue->impact,
                            'message' => $issue->message, 'detected_at' => $this->issues->databaseTimestamp($issue->detectedAt ?? null),
                        ]);
                    }
                }
            }
            return $batchId;
        });
    }

    /** @param list<string> $candidateUrls
     * @return list<stdClass>
     */
    public function forPageCandidates(array $candidateUrls): array
    {
        $pages = [];
        foreach ($candidateUrls as $url) {
            $found = $this->db->fetchAssociative('SELECT id, page_url FROM tl_veratag_page WHERE page_url_hash = ?', [hash('sha256', $url)]);
            if ($found === false) {
                continue;
            }
            if (!is_string($found['page_url']) || $found['page_url'] !== $url) {
                throw new InvalidPayload('Page URL hash collision or invalid stored URL.');
            }
            $content = $this->db->fetchAllAssociative('SELECT * FROM tl_veratag_content WHERE page_id = ?', [$found['id']]);
            $pages[] = (object) ['pageUrl' => $url, 'content' => $content];
        }
        return $pages;
    }

    public function contentCount(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM tl_veratag_content');
    }

    /** @return list<array<string, scalar|null>> */
    public function pageUrls(): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT p.page_url AS pageUrl, COUNT(c.id) AS contentCount FROM tl_veratag_page p '
            . 'LEFT JOIN tl_veratag_content c ON c.page_id = p.id GROUP BY p.id, p.page_url',
        );
    }

    public function removeAll(): void
    {
        $this->clearContent();
        $this->db->executeStatement('DELETE FROM tl_veratag_pull_batch');
    }

    private function clearContent(): void
    {
        foreach (
            ['tl_veratag_content_issue','tl_veratag_content','tl_veratag_page','tl_veratag_configuration',
            'tl_veratag_placement','tl_veratag_text_template','tl_veratag_renderer','tl_veratag_renderer_status'] as $table
        ) {
            $this->db->executeStatement('DELETE FROM ' . $table);
        }
    }
}
