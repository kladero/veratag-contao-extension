<?php

declare(strict_types=1);

namespace VeraTag\Contao\Backend;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use VeraTag\Contao\Bootstrap\GeneratedBuildConfig;
use VeraTag\Contao\Decoder\PullResponseDecoder;
use VeraTag\Contao\Domain\DisclosureSnapshot;
use VeraTag\Contao\Domain\SecretString;
use VeraTag\Contao\Exception\BackendFailure;
use VeraTag\Contao\Repository\SettingsRepository;
use VeraTag\Contao\Decoder\JsonDecoder;

final readonly class VeraTagClient
{
    public function __construct(
        private HttpClientInterface $http,
        private PullResponseDecoder $decoder,
        private SettingsRepository $settings,
        private JsonDecoder $json
    ) {
    }

    public function fetchSnapshot(SecretString $key): DisclosureSnapshot
    {
        return $this->decoder->decode($this->request('GET', '/cms-integrations/pull-synchronization', $key));
    }

    /** @return array{status:'ok'|'update_required'|'disabled',message:string|null} */
    public function compatibility(?SecretString $key): array
    {
        if ($key === null) {
            return ['status' => 'ok', 'message' => null];
        }
        try {
            $this->request('GET', '/cms-integrations/push-api', $key);
        } catch (BackendFailure $failure) {
            // Only the two named platform compatibility statuses block the UI.
            // Unrelated key, proxy and transport failures are reported by the
            // feature that needs the backend, not misidentified as an update.
            return match ($failure->backendStatus) {
                'CMS_PLUGIN_UPDATE_REQUIRED' => ['status' => 'update_required',
                    'message' => $failure->backendMessage ?? 'This extension requires an update.'],
                'CMS_PLUGIN_DISABLED' => ['status' => 'disabled',
                    'message' => $failure->backendMessage ?? 'This integration is disabled on the vera[tag] platform.'],
                default => ['status' => 'ok', 'message' => null],
            };
        }
        return ['status' => 'ok', 'message' => null];
    }

    public function removePush(SecretString $key): void
    {
        $this->request('DELETE', '/cms-integrations/push-api', $key);
    }

    public function request(string $method, string $path, SecretString $key, ?string $body = null): string
    {
        if (
            !in_array($path, ['/cms-integrations/pull-synchronization', '/cms-integrations/push-api',
            '/cms-integrations/push-api/enabled', '/cms-integrations/visitor-disclosure-language-settings'], true)
        ) {
            throw new BackendFailure('Outbound backend path is not permitted.');
        }
        try {
            $response = $this->http->request($method, rtrim(GeneratedBuildConfig::BACKEND_BASE_URL, '/') . $path, [
                'headers' => ['Authorization' => 'Bearer ' . $key->exposeForOutboundAuthentication(),
                    'Content-Type' => 'application/json',
                    'X-Cms-Plugin-Channel-Type' => GeneratedBuildConfig::CHANNEL_TYPE,
                    'X-Cms-Plugin-Version' => GeneratedBuildConfig::VERSION],
                'body' => $body,
                'max_redirects' => 0,
                'timeout' => 20,
            ]);
            $status = $response->getStatusCode();
            $raw = $response->getContent(false);
            if ($status < 200 || $status >= 300) {
                $error = json_decode($raw, false);
                $backendStatus = $error instanceof \stdClass && isset($error->status) && is_string($error->status)
                    ? $error->status : null;
                $backendMessage = $error instanceof \stdClass && isset($error->message) && is_string($error->message)
                    ? $error->message : null;
                throw new BackendFailure(
                    'vera[tag] backend returned HTTP ' . $status . '.',
                    $status,
                    $backendStatus,
                    $backendMessage
                );
            }
            return $raw;
        } catch (TransportExceptionInterface $error) {
            throw new BackendFailure('vera[tag] backend transport failed.', 0);
        }
    }
}
