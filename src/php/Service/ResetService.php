<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use Doctrine\DBAL\Connection;
use VeraTag\Contao\Backend\VeraTagClient;
use VeraTag\Contao\Domain\RendererFileName;
use VeraTag\Contao\Exception\BackendFailure;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Repository\DisclosureRepository;
use VeraTag\Contao\Repository\SettingsRepository;

final readonly class ResetService
{
    public function __construct(
        private Connection $db,
        private SettingsRepository $settings,
        private DisclosureRepository $disclosures,
        private VerificationFileStorage $verification,
        private VeraTagClient $client,
        private RendererDirectory $renderers
    ) {
    }

    /** @return array{ok:bool,backendRemovalWarning:string|null} */
    public function disconnect(string $origin, bool $notifyBackend): array
    {
        $warning = null;
        $key = $this->settings->pullKey();
        if ($notifyBackend && $key !== null) {
            try {
                $this->client->removePush($key);
            } catch (BackendFailure $failure) {
                // Remote deregistration cannot hold a local security reset hostage.
                $warning = 'Local connection removed, but remote push deregistration failed: ' . $failure->getMessage();
            }
        }
        $this->resetLocal($origin);
        return ['ok' => true, 'backendRemovalWarning' => $warning];
    }

    public function resetLocal(string $origin): void
    {
        $this->verification->remove($origin);
        $files = $this->db->fetchFirstColumn('SELECT file_name FROM tl_veratag_renderer');
        $folder = $this->renderers->path();
        foreach ($files as $file) {
            if (!is_string($file) || !RendererFileName::isValid($file)) {
                throw new InvalidPayload('A stored renderer filename is invalid.');
            }
            $path = $folder . '/' . $file;
            if ((file_exists($path) || is_link($path)) && (is_link($path) || !is_file($path) || !unlink($path))) {
                throw new InvalidPayload('Cannot remove an owned renderer file.');
            }
        }
        $this->db->transactional(function (): void {
            $this->disclosures->removeAll();
            $this->db->executeStatement('DELETE FROM tl_veratag_pull_attempt');
            $this->db->executeStatement('DELETE FROM tl_veratag_push_log');
            $this->db->executeStatement('DELETE FROM tl_veratag_job_lease');
            $this->settings->reset();
        });
    }
}
