<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use VeraTag\Contao\Backend\VeraTagClient;
use VeraTag\Contao\Exception\BackendFailure;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Domain\DisclosureLanguageMode;
use VeraTag\Contao\Domain\SupportedLanguage;
use VeraTag\Contao\Domain\LanguageSettings;
use VeraTag\Contao\Repository\DisclosureRepository;
use VeraTag\Contao\Repository\SettingsRepository;

final readonly class PullSynchronizer
{
    public function __construct(
        private Connection $db,
        private SettingsRepository $settings,
        private DisclosureRepository $disclosures,
        private VeraTagClient $client,
        private RendererSynchronizer $renderers,
        private ContentIssueReconciler $issues,
        private JobLease $leases
    ) {
    }

    /** @return array{ok:bool, message:string, batchId:int|null, receivedDisclosureEntryCount:int|null} */
    public function run(): array
    {
        $key = $this->settings->keyForBackend();
        if ($key === null) {
            throw new InvalidPayload('Connect a pull API key before synchronizing.');
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $holder = $this->leases->acquire('pull');
        if ($holder === null) {
            throw new InvalidPayload('A pull synchronization is already in progress.');
        }
        try {
            $snapshot = $this->client->fetchSnapshot($key);
            $count = array_sum(array_map(static fn ($page): int => count($page->content), $snapshot->pages));
            // Validate the full channel contract before changing any snapshot rows.
            $modeRaw = $snapshot->channel->visitorPreferredDisclosureLanguageMode ?? null;
            $fallbackRaw = $snapshot->channel->visitorFallbackDisclosureLanguageBcp47 ?? null;
            $mode = is_string($modeRaw) ? DisclosureLanguageMode::tryFrom($modeRaw) : null;
            $fallback = is_string($fallbackRaw) ? SupportedLanguage::tryFrom($fallbackRaw) : null;
            if ($mode === null || $fallback === null) {
                throw new InvalidPayload('Channel language settings are unsupported or missing.');
            }
            $language = new LanguageSettings($mode, $fallback, true);
            $batchId = $this->db->transactional(function () use ($snapshot, $now, $language, $count): int {
                $batchId = $this->disclosures->replaceSnapshot($snapshot, $now);
                $this->issues->reconcileAll();
                $this->settings->saveValue('channel', $snapshot->channel);
                $this->settings->updateLanguage($language);
                $this->settings->recordNextPullDue($now->modify('+2700 seconds'));
                $this->db->insert('tl_veratag_pull_attempt', ['started_at' => $now->format('Y-m-d H:i:s'),
                    'finished_at' => gmdate('Y-m-d H:i:s'), 'http_code' => 200, 'http_status_text' => 'OK',
                    'status_source' => 'remote-backend-response','ok' => true,'message' => 'Disclosures synchronized.',
                    'received_count' => $count,'batch_id' => $batchId], ['ok' => Types::BOOLEAN]);
                return $batchId;
            });
            // Fetch static renderers only after the new snapshot commits.
            $this->renderers->reconcileAfterContentChange();
            return ['ok' => true,'message' => 'Disclosures synchronized.','batchId' => $batchId,'receivedDisclosureEntryCount' => $count];
        } catch (BackendFailure | InvalidPayload $failure) {
            $this->settings->recordNextPullDue($now->modify('+2700 seconds'));
            $this->db->insert('tl_veratag_pull_attempt', ['started_at' => $now->format('Y-m-d H:i:s'),
                'finished_at' => gmdate('Y-m-d H:i:s'),'http_code' => $failure instanceof BackendFailure ? $failure->httpStatus : 0,
                'http_status_text' => 'Failure','status_source' => 'local-plugin','ok' => false,
                'message' => $failure->getMessage(),'received_count' => null,'batch_id' => null], ['ok' => Types::BOOLEAN]);
            throw $failure;
        } finally {
            $this->leases->release('pull', $holder);
        }
    }
}
