<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use VeraTag\Contao\Bootstrap\GeneratedBuildConfig;
use VeraTag\Contao\Domain\RendererFileName;
use VeraTag\Contao\Exception\BackendFailure;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Repository\SettingsRepository;

final readonly class RendererSynchronizer
{
    private const MAX_BYTES = 1048576;

    public function __construct(
        private Connection $db,
        private SettingsRepository $settings,
        private HttpClientInterface $http,
        private RendererDirectory $directory,
        private JobLease $leases
    ) {
    }

    /** @return array{ok:bool,message:string,statuses:list<array<string,scalar|null>>} */
    public function run(): array
    {
        $key = $this->settings->keyForBackend();
        if ($key === null) {
            throw new InvalidPayload('Configure the channel pull key before synchronizing render scripts.');
        }
        $holder = $this->leases->acquire('renderer');
        if ($holder === null) {
            throw new InvalidPayload('Renderer synchronization is already in progress.');
        }
        try {
            $rows = $this->db->fetchAllAssociative('SELECT * FROM tl_veratag_renderer ORDER BY file_name');
            foreach ($rows as $row) {
                if (!is_string($row['file_name']) || !is_string($row['required_version'])) {
                    throw new InvalidPayload('Stored renderer requirement is malformed.');
                }
                $file = $row['file_name'];
                $version = $row['required_version'];
                if ($this->isValidCachedFile($file, $row)) {
                    $this->recordStatus($file, true, null, 200);
                    continue;
                }
                try {
                    $bytes = $this->fetch($key->exposeForOutboundAuthentication(), $version);
                    $folder = $this->directory->ensure();
                    $target = $folder . '/' . $file;
                    $temporary = tempnam($folder, '.veratag-');
                    if ($temporary === false) {
                        throw new BackendFailure('Unable to reserve local renderer file.');
                    }
                    try {
                        if (
                            file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes)
                            || !chmod($temporary, 0644) || !rename($temporary, $target)
                        ) {
                            throw new BackendFailure('Unable to install local renderer atomically.');
                        }
                    } finally {
                        if (is_file($temporary)) {
                            unlink($temporary);
                        }
                    }
                    $this->db->update('tl_veratag_renderer', [
                        'cached_version' => $version, 'relative_path' => 'veratag/render-scripts/' . $file,
                        'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
                        'modified_at' => gmdate('Y-m-d H:i:s'),
                    ], ['file_name' => $file]);
                    $this->recordStatus($file, true, null, 200);
                } catch (BackendFailure $failure) {
                    // Each row must expose its failed fetch without losing valid sibling renderer files.
                    $this->recordStatus($file, false, $failure->getMessage(), $failure->httpStatus);
                }
            }
            $this->removeObsoleteFiles($rows);
            $this->settings->saveValue('next_renderer_due', (object) ['utc' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))
                ->modify('+2700 seconds')->format(DATE_ATOM)]);
            return $this->status();
        } finally {
            $this->leases->release('renderer', $holder);
        }
    }

    /** @param list<array<string, mixed>> $requiredRows Database rows are decoded at this boundary. */
    private function removeObsoleteFiles(array $requiredRows): void
    {
        $required = [];
        foreach ($requiredRows as $row) {
            if (!isset($row['file_name']) || !is_string($row['file_name'])) {
                throw new InvalidPayload('Stored renderer filename is invalid.');
            }
            $this->safeName($row['file_name']);
            $required[$row['file_name']] = true;
        }
        $folder = $this->directory->ensure();
        $names = scandir($folder);
        if (!is_array($names)) {
            throw new InvalidPayload('Cannot inspect local renderer directory.');
        }
        foreach ($names as $name) {
            if (!RendererFileName::isValid($name) || isset($required[$name])) {
                continue;
            }
            $path = $folder . '/' . $name;
            if (is_link($path) || !is_file($path) || !unlink($path)) {
                throw new InvalidPayload('Cannot remove an obsolete local renderer.');
            }
        }
    }

    /** A renderer fault is reported independently after content has committed. */
    public function reconcileAfterContentChange(): void
    {
        try {
            $this->run();
            $this->settings->saveValue('renderer_reconciliation_warning', (object) ['message' => '']);
        } catch (BackendFailure | InvalidPayload $failure) {
            // A script-cache failure cannot roll back a successfully applied
            // snapshot or authenticated instruction; retain a visible warning.
            $this->settings->saveValue('renderer_reconciliation_warning', (object) ['message' => $failure->getMessage()]);
        }
    }

    /** @return array{ok:bool,message:string,statuses:list<array<string,scalar|null>>} */
    public function status(): array
    {
        $statuses = [];
        $ok = true;
        foreach (
            $this->db->fetchAllAssociative('SELECT r.*, s.last_fetch_at, s.last_fetch_ok, s.last_error_message
            FROM tl_veratag_renderer r LEFT JOIN tl_veratag_renderer_status s ON r.file_name = s.file_name ORDER BY r.file_name') as $row
        ) {
            if (!is_string($row['file_name'])) {
                throw new InvalidPayload('Invalid renderer filename stored in Contao database.');
            }
            $valid = $this->isValidCachedFile($row['file_name'], $row);
            if (!$valid) {
                $ok = false;
            }
            $statuses[] = ['fileName' => $row['file_name'], 'requiredVersion' => $row['required_version'],
                'cachedVersion' => $valid ? $row['cached_version'] : null,
                'lastFetchOk' => $valid && (bool) $row['last_fetch_ok'],
                'lastFetchErrorMessage' => $row['last_error_message'], 'lastFetchAt' => $row['last_fetch_at']];
        }
        $warning = $this->settings->value('renderer_reconciliation_warning');
        if ($warning !== null && (!isset($warning->message) || !is_string($warning->message))) {
            throw new InvalidPayload('Stored render reconciliation warning is invalid.');
        }
        if ($warning !== null && $warning->message !== '') {
            $ok = false;
        }
        return ['ok' => $ok, 'message' => $warning !== null && $warning->message !== ''
            ? $warning->message : ($ok ? 'Required render scripts are cached.' : 'Some required render scripts are unavailable.'),
            'statuses' => $statuses];
    }

    public function isValidCachedFile(string $file, array $row): bool
    {
        $this->safeName($file);
        if (
            !is_string($row['required_version']) || !is_string($row['cached_version'])
            || $row['required_version'] !== $row['cached_version']
            || !is_string($row['sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $row['sha256'])
        ) {
            return false;
        }
        $path = $this->directory->path() . '/' . $file;
        if (is_link($path) || !is_file($path) || filesize($path) !== (int) $row['size_bytes']) {
            return false;
        }
        $digest = hash_file('sha256', $path);
        if (!is_string($digest)) {
            throw new InvalidPayload('Unable to verify the local renderer file digest.');
        }
        return hash_equals($row['sha256'], $digest);
    }

    public function publicUrl(string $file, string $version): string
    {
        $this->safeName($file);
        if ($version === '' || strlen($version) > 64) {
            throw new InvalidPayload('Renderer version is not a valid cache key.');
        }
        return '/veratag/render-scripts/' . rawurlencode($file) . '?ver=' . rawurlencode($version);
    }

    private function safeName(string $name): void
    {
        if (!RendererFileName::isValid($name)) {
            throw new InvalidPayload('Unsafe renderer filename encountered.');
        }
    }

    private function fetch(string $secret, string $version): string
    {
        if (trim($version) === '' || strlen($version) > 64) {
            throw new InvalidPayload('An invalid renderer version was requested.');
        }
        $url = rtrim(GeneratedBuildConfig::BACKEND_BASE_URL, '/') . '/cms-integrations/render-script?version=' . rawurlencode($version);
        try {
            $response = $this->http->request('GET', $url, [
                'headers' => ['Authorization' => 'Bearer ' . $secret,
                    'X-Cms-Plugin-Channel-Type' => GeneratedBuildConfig::CHANNEL_TYPE,
                    'X-Cms-Plugin-Version' => GeneratedBuildConfig::VERSION],
                'max_redirects' => 0, 'timeout' => 20,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new BackendFailure('Render script backend returned HTTP ' . $status . '.', $status);
            }
            $bytes = '';
            foreach ($this->http->stream($response) as $chunk) {
                if ($chunk->isTimeout()) {
                    throw new BackendFailure('Render-script download timed out.');
                }
                $bytes .= $chunk->getContent();
                if (strlen($bytes) > self::MAX_BYTES) {
                    $response->cancel();
                    throw new BackendFailure('Renderer exceeds the 1 MiB download limit.');
                }
            }
            if ($bytes === '') {
                throw new BackendFailure('Backend returned an empty renderer.');
            }
            return $bytes;
        } catch (TransportExceptionInterface $failure) {
            throw new BackendFailure('Renderer download failed: transport unavailable.');
        }
    }

    private function recordStatus(string $file, bool $success, ?string $message, int $httpStatus): void
    {
        $data = ['file_name' => $file, 'last_fetch_at' => gmdate('Y-m-d H:i:s'),
            'last_fetch_ok' => $success, 'last_error_message' => $message, 'http_status' => $httpStatus];
        $this->db->transactional(function () use ($file, $data): void {
            $this->db->delete('tl_veratag_renderer_status', ['file_name' => $file]);
            $this->db->insert('tl_veratag_renderer_status', $data, ['last_fetch_ok' => Types::BOOLEAN]);
        });
    }
}
