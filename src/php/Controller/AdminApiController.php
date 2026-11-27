<?php

declare(strict_types=1);

namespace VeraTag\Contao\Controller;

use Doctrine\DBAL\Connection;
use stdClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use VeraTag\Contao\Backend\VeraTagClient;
use VeraTag\Contao\Bootstrap\GeneratedBuildConfig;
use VeraTag\Contao\Decoder\JsonDecoder;
use VeraTag\Contao\Domain\DisclosureLanguageMode;
use VeraTag\Contao\Domain\LanguageSettings;
use VeraTag\Contao\Domain\SecretString;
use VeraTag\Contao\Domain\SupportedLanguage;
use VeraTag\Contao\Exception\BackendFailure;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Repository\DisclosureRepository;
use VeraTag\Contao\Repository\SettingsRepository;
use VeraTag\Contao\Service\HostSetupService;
use VeraTag\Contao\Service\PullSynchronizer;
use VeraTag\Contao\Service\ResetService;
use VeraTag\Contao\Service\VerificationFileStorage;

final readonly class AdminApiController
{
    public function __construct(
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrfTokens,
        private string $csrfTokenName,
        private SettingsRepository $settings,
        private DisclosureRepository $disclosures,
        private PullSynchronizer $pull,
        private VerificationFileStorage $verification,
        private HostSetupService $setup,
        private ResetService $reset,
        private VeraTagClient $backend,
        private JsonDecoder $json,
        private Connection $db,
        private UrlGeneratorInterface $router,
        private \VeraTag\Contao\Service\RendererSynchronizer $renderer,
    ) {
    }

    #[Route(
        '%contao.backend.route_prefix%/veratag/api/{resource}',
        name: 'veratag_contao_api',
        requirements: ['resource' => '.+'],
        defaults: ['_scope' => 'backend'],
        methods: ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']
    )]
    public function __invoke(Request $request, string $resource): JsonResponse
    {
        if (!$this->authorization->isGranted('ROLE_ADMIN')) {
            return $this->error('veratag_admin_forbidden', 'Contao administrator permission is required.', 403);
        }
        $token = $request->headers->get('X-Veratag-Request-Token');
        if (!is_string($token) || !$this->csrfTokens->isTokenValid(new CsrfToken($this->csrfTokenName, $token))) {
            return $this->error('veratag_admin_csrf_invalid', 'Contao request token is invalid.', 403);
        }
        $method = $request->getMethod();
        $origin = $request->getSchemeAndHttpHost() . $request->getBasePath();
        try {
            $result = match ($method . ' ' . $resource) {
                'GET settings' => $this->settingsResponse(),
                'POST settings' => $this->updateSettings($request),
                'PUT visitor-disclosure-language-settings' => $this->updateLanguage($request),
                'POST host-setup' => $this->prepareHost($request),
                'GET verification-file' => ['verificationFile' => $this->verification->getState($origin)],
                'POST verification-file' => $this->setVerification($request, $origin),
                'DELETE verification-file' => ['verificationFile' => $this->verification->remove($origin)],
                'GET pull-synchronization/status' => $this->pullStatus(),
                'POST pull-synchronization/run' => $this->runPull($request),
                'GET raw-disclosures' => $this->rawDisclosures(),
                'GET content-overview' => $this->contentOverview($request),
                'GET content-overview/page-urls' => ['pageUrls' => $this->disclosures->pageUrls()],
                'GET render-script-sync/status' => $this->renderer->status(),
                'POST render-script-sync/pull' => $this->runRenderer($request),
                'GET push-api' => $this->pushStatus(),
                'PUT push-api' => $this->configurePush($request),
                'PATCH push-api/enabled' => $this->enablePush($request),
                'DELETE push-api' => $this->removePush(),
                'GET push-api/recent' => $this->recentPushes($request),
                'POST unregister-from-channel' => $this->resetConnection($request, $origin),
                default => throw new InvalidPayload('Unknown administrator resource or method.', 404),
            };
            return new JsonResponse($result, 200, ['Cache-Control' => 'private, no-store']);
        } catch (InvalidPayload $failure) {
            $status = $failure->getCode();
            return $this->error('veratag_admin_invalid_input', $failure->getMessage(), $status >= 400 && $status < 500 ? $status : 400);
        } catch (BackendFailure $failure) {
            $status = $failure->httpStatus;
            return $this->error('veratag_backend_failure', $failure->getMessage(), $status >= 400 && $status <= 599 ? $status : 502);
        }
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(
            ['code' => $code, 'message' => $message, 'data' => ['status' => $status]],
            $status,
            ['Cache-Control' => 'no-store']
        );
    }

    /** @return array<string, array<string, scalar|null>|list<array<string, scalar|null>>|scalar|null> */
    private function settingsResponse(): array
    {
        $key = $this->settings->pullKey();
        $channel = $this->settings->value('channel');
        $language = $this->settings->language();
        $path = $channel?->paths->channelDashboardPath ?? null;
        if ($path !== null && (!is_string($path) || !str_starts_with($path, '/') || str_starts_with($path, '//'))) {
            throw new InvalidPayload('Stored channel dashboard path must be an origin-relative path.');
        }
        $response = [
            'apiKey' => $key?->exposeForOutboundAuthentication() ?? '',
            'channelDashboardUrl' => $path === null ? '' : rtrim(GeneratedBuildConfig::DASHBOARD_BASE_URL, '/') . $path,
            'channelDisplayName' => $this->nullableChannelName($channel),
            'channelVisitorDisclosureLanguageSettings' => $language === null
                ? ['preferredMode' => '', 'fallbackLanguageBcp47' => '', 'hasBeenSynced' => false]
                : ['preferredMode' => $language->preferredMode->value,
                    'fallbackLanguageBcp47' => $language->fallbackLanguageBcp47->value,
                    'hasBeenSynced' => $language->hasBeenSynced],
            'compatibility' => $this->compatibility($key),
            'hasConnectedSuccessfullyAtLeastOnce' => $this->db->fetchOne('SELECT id FROM tl_veratag_pull_batch ORDER BY id DESC LIMIT 1') !== false,
            'hostSetup' => $this->setup->status(),
            'lastPullSynchronizationStatus' => $this->latestAttempt(),
            'veratagDashboardBaseUrl' => GeneratedBuildConfig::DASHBOARD_BASE_URL,
        ];
        return $response;
    }

    private function nullableChannelName(?stdClass $channel): string
    {
        $name = $channel?->displayName;
        if ($name === null) {
            return '';
        }
        if (!is_string($name)) {
            throw new InvalidPayload('Stored channel display name is invalid.');
        }
        return $name;
    }

    /** @return array{status:string,message:string|null} */
    private function compatibility(?SecretString $key): array
    {
        return $this->backend->compatibility($key);
    }

    /** @return array<string, scalar|array<string, scalar|null>|null> */
    private function updateSettings(Request $request): array
    {
        $input = $this->json->parseObject($request->getContent());
        if (property_exists($input, 'apiKey')) {
            if (!is_string($input->apiKey)) {
                throw new InvalidPayload('apiKey must be a string.');
            }
            $next = trim($input->apiKey);
            $current = $this->settings->pullKey()?->exposeForOutboundAuthentication() ?? '';
            if ($next !== $current) {
                if ($next === '') {
                    $this->settings->clearPullKey();
                } else {
                    $this->settings->savePullKey(new SecretString($next));
                    $this->pull->run();
                }
            }
        }
        return $this->settingsResponse();
    }

    /** @return array{preferredMode:string,fallbackLanguageBcp47:string,hasBeenSynced:bool} */
    private function updateLanguage(Request $request): array
    {
        $input = $this->json->parseObject($request->getContent());
        $mode = isset($input->preferredMode) && is_string($input->preferredMode)
            ? DisclosureLanguageMode::tryFrom($input->preferredMode) : null;
        $fallback = isset($input->fallbackLanguageBcp47) && is_string($input->fallbackLanguageBcp47)
            ? SupportedLanguage::tryFrom($input->fallbackLanguageBcp47) : null;
        if ($mode === null || $fallback === null) {
            throw new InvalidPayload('A supported disclosure-language mode and fallback are required.');
        }
        $current = $this->settings->language();
        if ($current === null || !$current->hasBeenSynced) {
            throw new InvalidPayload('Language settings cannot change before the initial successful channel sync.');
        }
        $key = $this->requirePullKey();
        $this->backend->request(
            'PUT',
            '/cms-integrations/visitor-disclosure-language-settings',
            $key,
            json_encode(['preferredMode' => $mode->value, 'fallbackLanguageBcp47' => $fallback->value], JSON_THROW_ON_ERROR)
        );
        $this->settings->updateLanguage(new LanguageSettings($mode, $fallback, true));
        return ['preferredMode' => $mode->value, 'fallbackLanguageBcp47' => $fallback->value, 'hasBeenSynced' => true];
    }

    private function prepareHost(Request $request): array
    {
        $this->emptyObject($request);
        return $this->setup->prepare();
    }

    private function setVerification(Request $request, string $origin): array
    {
        $input = $this->json->parseObject($request->getContent());
        if (!isset($input->verificationFileToken) || !is_string($input->verificationFileToken)) {
            throw new InvalidPayload('verificationFileToken must be a string.');
        }
        return ['verificationFile' => $this->verification->configure($input->verificationFileToken, $origin)];
    }

    /** @return array<string,scalar|array<string,scalar|null>|null> */
    private function pullStatus(): array
    {
        $batch = $this->db->fetchAssociative('SELECT registered_count, fetched_at FROM tl_veratag_pull_batch ORDER BY id DESC LIMIT 1');
        return [
            'entryCount' => $batch === false ? null : (int) $batch['registered_count'],
            'lastPullSynchronizationStatus' => $this->latestAttempt(),
            'nextPullSynchronizationAt' => $this->settings->nextPullDue()?->format(DATE_ATOM),
            'storedContentCount' => $this->disclosures->contentCount(),
            'storedContentSynchronizedAt' => $batch === false ? null : (string) $batch['fetched_at'],
        ];
    }

    /** @return array{httpResponseCode:int,httpStatusText:string,message:string,ok:bool,receivedDisclosureEntryCount:int|null,statusSource:string,updated_at:string} */
    private function latestAttempt(): array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM tl_veratag_pull_attempt ORDER BY id DESC LIMIT 1');
        if ($row === false) {
            return ['httpResponseCode' => 0, 'httpStatusText' => '', 'message' => '', 'ok' => false,
                'receivedDisclosureEntryCount' => null, 'statusSource' => 'local-plugin', 'updated_at' => ''];
        }
        if (!in_array($row['status_source'], ['local-plugin', 'remote-backend-response', 'remote-http-protocol'], true)) {
            throw new InvalidPayload('Stored attempt status source is unknown.');
        }
        return ['httpResponseCode' => (int) $row['http_code'], 'httpStatusText' => (string) $row['http_status_text'],
            'message' => (string) $row['message'], 'ok' => (bool) $row['ok'],
            'receivedDisclosureEntryCount' => $row['received_count'] === null ? null : (int) $row['received_count'],
            'statusSource' => (string) $row['status_source'], 'updated_at' => (string) $row['finished_at']];
    }

    private function runPull(Request $request): array
    {
        $this->emptyObject($request);
        $run = $this->pull->run();
        return $this->pullStatus() + $run;
    }

    private function emptyObject(Request $request): void
    {
        $input = $this->json->parseObject($request->getContent());
        if (get_object_vars($input) !== []) {
            throw new InvalidPayload('An empty JSON object is required.');
        }
    }

    private function requirePullKey(): SecretString
    {
        $key = $this->settings->keyForBackend();
        if ($key === null) {
            throw new InvalidPayload('Configure a pull API key before using this operation.');
        }
        return $key;
    }

    private function rawDisclosures(): array
    {
        $channel = $this->settings->value('channel');
        $paths = $this->channelPaths($channel);
        $dictionary = [];
        foreach (
            ['configurations' => 'tl_veratag_configuration', 'placements' => 'tl_veratag_placement',
            'textTemplates' => 'tl_veratag_text_template'] as $key => $table
        ) {
            $dictionary[$key] = new stdClass();
            foreach ($this->db->fetchAllAssociative('SELECT * FROM ' . $table) as $row) {
                $ref = $row['ref'];
                if (!is_string($ref)) {
                    throw new InvalidPayload('Stored dictionary reference is not a string.');
                }
                $dictionary[$key]->{$ref} = $this->dictionaryEntry($key, $row);
            }
        }
        $pages = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM tl_veratag_page ORDER BY id') as $page) {
            $entries = [];
            foreach ($this->db->fetchAllAssociative('SELECT * FROM tl_veratag_content WHERE page_id = ? ORDER BY id', [$page['id']]) as $row) {
                $entries[] = $this->rawContent($row);
            }
            $pages[] = ['pageUrl' => $page['page_url'], 'content' => $entries];
        }
        return ['channelDetails' => ['displayName' => $channel?->displayName ?? null, 'paths' => $paths,
                'pushApiStatus' => $channel?->pushApiStatus ?? null],
            'configurations' => $dictionary['configurations'], 'placements' => $dictionary['placements'],
            'textTemplates' => $dictionary['textTemplates'], 'pages' => $pages];
    }

    /** The initial channel is an explicitly empty set of deep links. */
    private function channelPaths(?stdClass $channel): stdClass
    {
        $stored = $channel?->paths ?? new stdClass();
        if (!$stored instanceof stdClass) {
            throw new InvalidPayload('Stored channel paths must be an object.');
        }
        $paths = new stdClass();
        foreach (
            ['channelDashboardPath', 'channelDisclosureConfigurationsPath',
            'channelDisclosureTextTemplatesPath', 'channelDisclosurePlacementsPath',
            'channelContentManagementPath', 'channelSettingsPath'] as $name
        ) {
            $value = $stored->{$name} ?? '';
            if (!is_string($value)) {
                throw new InvalidPayload('Stored channel path must be a string: ' . $name);
            }
            $paths->{$name} = $value;
        }
        return $paths;
    }

    private function dictionaryEntry(string $kind, array $row): array
    {
        if ($kind === 'configurations') {
            return ['name' => $row['name'], 'issues' => $this->dbJson($row['issues_json']),
                'placementRefs' => $this->dbJson($row['placement_refs_json']), 'slots' => $this->dbJson($row['slots_json'])];
        }
        if ($kind === 'placements') {
            return ['name' => $row['name'], 'issues' => $this->dbJson($row['issues_json']),
                'schema' => ['schemaName' => $row['schema_name'], 'schemaVersion' => $row['schema_version']],
                'renderScript' => ['fileName' => $row['render_file'], 'scriptReleaseVersion' => $row['render_version']],
                'rawParams' => $this->dbJson($row['params_json']),
                'slotBindings' => $this->dbJson($row['slot_bindings_json'])];
        }
        return ['name' => $row['name'], 'issues' => $this->dbJson($row['issues_json']),
            'texts' => $this->dbJson($row['texts_json'])];
    }

    /** The DBAL row is native untyped data; JSON fields are decoded and validated at this boundary. */
    private function dbJson(mixed $value): mixed
    {
        if (!is_string($value)) {
            throw new InvalidPayload('Stored JSON column is not a string.');
        }
        return json_decode($value, false, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array<string,mixed> $row */
    private function rawContent(array $row): array
    {
        $issues = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM tl_veratag_content_issue WHERE content_id = ? ORDER BY id', [$row['id']]) as $issue) {
            $issues[] = ['id' => $issue['source_issue_id'] === null ? null : (int) $issue['source_issue_id'],
                'reason' => $issue['reason'], 'impact' => $issue['impact'],
                'message' => $issue['message'], 'detectedAt' => $issue['detected_at']];
        }
        return ['contentId' => $row['content_id'], 'contentType' => $row['content_type'],
            'contentHtmlTag' => $row['html_tag'], 'contentDisplay' => $this->dbJson($row['display_json']),
            'disclosureType' => $row['disclosure_type'], 'configurationRef' => $row['configuration_ref'],
            'shouldBeDisclosed' => $row['should_disclose'] === null ? null : (bool) $row['should_disclose'],
            'issues' => $issues];
    }

    private function contentOverview(Request $request): array
    {
        $pageSize = $this->integerQuery($request, 'pageSize', 10, 1, 100);
        $pageNumber = $this->integerQuery($request, 'pageNumber', 1, 1, 21474836);
        $sortBy = $request->query->get('sortBy');
        $field = match ($sortBy) {
            null, '', 'ADDED_ORDER' => 'c.id', 'CONTENT_TYPE' => 'c.content_type',
            'DISCLOSURE_TYPE' => 'c.disclosure_type', 'PAGE_URL' => 'p.page_url',
            default => throw new InvalidPayload('Invalid content sorting field.'),
        };
        $sortDirection = $request->query->get('sortDir', 'asc');
        if (!in_array($sortDirection, ['asc', 'desc'], true)) {
            throw new InvalidPayload('Invalid sorting direction.');
        }
        $filters = [];
        $params = [];
        $search = $request->query->get('searchText', '');
        if (!is_string($search)) {
            throw new InvalidPayload('Search text must be a string.');
        }
        if ($search !== '') {
            $filters[] = '(c.content_id LIKE ? OR p.page_url LIKE ? OR c.content_type LIKE ?)';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
            $params[] = '%' . $search . '%';
        }
        foreach (
            ['contentType' => 'c.content_type', 'disclosureType' => 'c.disclosure_type',
            'pageUrl' => 'p.page_url', 'issueImpact' => 'i.impact'] as $key => $column
        ) {
            $items = $request->query->all($key);
            if ($items === []) {
                continue;
            }
            foreach ($items as $item) {
                if (!is_string($item)) {
                    throw new InvalidPayload('Filter values must be strings.');
                }
            }
            $filters[] = $column . ' IN (' . implode(',', array_fill(0, count($items), '?')) . ')';
            array_push($params, ...$items);
        }
        $disclosed = $request->query->get('isDisclosed');
        if ($disclosed !== null && $disclosed !== '') {
            if (!in_array($disclosed, ['true','false'], true)) {
                throw new InvalidPayload('isDisclosed must be true or false.');
            }
            $filters[] = 'c.should_disclose = ?';
            $params[] = $disclosed === 'true' ? 1 : 0;
        }
        $from = ' FROM tl_veratag_content c JOIN tl_veratag_page p ON p.id = c.page_id
            LEFT JOIN tl_veratag_content_issue i ON i.content_id = c.id';
        $where = $filters === [] ? '' : ' WHERE ' . implode(' AND ', $filters);
        $total = (int) $this->db->fetchOne('SELECT COUNT(DISTINCT c.id)' . $from . $where, $params);
        $limit = ' ORDER BY ' . $field . ' ' . strtoupper($sortDirection) . ', c.id ASC LIMIT ' . $pageSize
            . ' OFFSET ' . (($pageNumber - 1) * $pageSize);
        $rows = $this->db->fetchAllAssociative('SELECT DISTINCT c.*, p.page_url' . $from . $where . $limit, $params);
        $content = [];
        foreach ($rows as $row) {
            $raw = $this->rawContent($row);
            $configName = $row['configuration_ref'] === null ? null
                : $this->db->fetchOne('SELECT name FROM tl_veratag_configuration WHERE ref = ?', [$row['configuration_ref']]);
            $content[] = ['id' => $raw['contentId'], 'pageUrl' => $row['page_url'],
                'contentType' => $raw['contentType'], 'contentHtmlTag' => $raw['contentHtmlTag'],
                'contentDisplay' => $raw['contentDisplay'], 'disclosureType' => $raw['disclosureType'],
                'configurationRef' => $raw['configurationRef'],
                'configurationName' => $configName === false ? null : $configName,
                'isDisclosed' => $raw['shouldBeDisclosed'], 'issues' => $raw['issues']];
        }
        return $this->pagedResponse($content, $total, $pageNumber, $pageSize);
    }

    private function integerQuery(Request $request, string $key, int $default, int $min, int $max): int
    {
        $raw = $request->query->get($key);
        if ($raw === null) {
            return $default;
        }
        if (!is_string($raw) || !ctype_digit($raw) || strlen($raw) > 9) {
            throw new InvalidPayload('Query parameter must be a positive integer: ' . $key);
        }
        $value = (int) $raw;
        if ($value < $min || $value > $max) {
            throw new InvalidPayload('Query parameter is outside its supported range: ' . $key);
        }
        return $value;
    }

    private function pagedResponse(array $content, int $total, int $page, int $size): array
    {
        $pages = (int) ceil($total / $size);
        return ['content' => $content, 'totalPages' => $pages, 'totalElements' => $total,
            'pageNumber' => $page - 1, 'pageSize' => $size,
            'first' => $page === 1, 'last' => $page >= $pages,
            'numberOfElements' => count($content), 'empty' => $content === []];
    }

    private function runRenderer(Request $request): array
    {
        $this->emptyObject($request);
        return $this->renderer->run();
    }

    private function pushStatus(): array
    {
        $url = $this->router->generate('veratag_contao_push_receive', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $key = $this->settings->keyForBackend();
        if ($key === null) {
            return ['configured' => false, 'enabled' => false, 'endpointUrl' => null,
                'hasCredential' => false, 'secretStub' => null, 'lastPushAttemptAt' => null,
                'lastPushAttemptStatus' => null, 'lastPushAttemptStatusMessage' => null,
                'lastSuccessfulPushAt' => null, 'lastSuccessfulPushMessage' => null, 'receivingUrl' => $url];
        }
        $remote = $this->json->parseObject($this->backend->request('GET', '/cms-integrations/push-api', $key));
        foreach (['configured','enabled','hasCredential'] as $field) {
            if (!property_exists($remote, $field) || !is_bool($remote->{$field})) {
                throw new BackendFailure('vera[tag] push status response has an invalid boolean field: ' . $field);
            }
        }
        foreach (
            ['endpointUrl','secretStub','lastPushAttemptAt','lastPushAttemptStatus',
            'lastPushAttemptStatusMessage','lastSuccessfulPushAt','lastSuccessfulPushMessage'] as $field
        ) {
            if (!property_exists($remote, $field) || $remote->{$field} !== null && !is_string($remote->{$field})) {
                throw new BackendFailure('vera[tag] push status response has an invalid nullable field: ' . $field);
            }
        }
        return get_object_vars($remote) + ['receivingUrl' => $url];
    }

    private function configurePush(Request $request): array
    {
        $this->emptyObject($request);
        $secret = new SecretString(bin2hex(random_bytes(32)));
        $url = $this->router->generate('veratag_contao_push_receive', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $key = $this->requirePullKey();
        $this->backend->request('PUT', '/cms-integrations/push-api', $key, json_encode([
            'endpointUrl' => $url, 'secret' => $secret->exposeForOutboundAuthentication()], JSON_THROW_ON_ERROR));
        $this->settings->savePushSecret($secret);
        $this->settings->setPushEnabled(true);
        return $this->pushStatus();
    }

    private function enablePush(Request $request): array
    {
        $input = $this->json->parseObject($request->getContent());
        if (!isset($input->enabled) || !is_bool($input->enabled)) {
            throw new InvalidPayload('enabled must be a boolean.');
        }
        $this->backend->request(
            'PATCH',
            '/cms-integrations/push-api/enabled',
            $this->requirePullKey(),
            json_encode(['enabled' => $input->enabled], JSON_THROW_ON_ERROR)
        );
        $this->settings->setPushEnabled($input->enabled);
        return $this->pushStatus();
    }

    private function removePush(): array
    {
        $this->backend->removePush($this->requirePullKey());
        $this->settings->clearPushSecret();
        $this->settings->setPushEnabled(false);
        return $this->pushStatus();
    }

    private function recentPushes(Request $request): array
    {
        $page = $this->integerQuery($request, 'pageNumber', 1, 1, 21474836);
        $size = $this->integerQuery($request, 'pageSize', 5, 1, 200);
        $count = (int) $this->db->fetchOne('SELECT COUNT(*) FROM tl_veratag_push_log');
        $rows = $this->db->fetchAllAssociative('SELECT * FROM tl_veratag_push_log ORDER BY id DESC LIMIT ' . $size . ' OFFSET ' . ($page - 1) * $size);
        $content = [];
        foreach ($rows as $row) {
            $content[] = ['id' => (int) $row['id'], 'receivedAt' => $row['received_at'],
                'instruction' => $row['instruction'], 'ref' => $row['ref'],
                'appliedSuccessfully' => (bool) $row['applied_successfully'],
                'errorMessage' => $row['error_message']];
        }
        return $this->pagedResponse($content, $count, $page, $size);
    }

    private function resetConnection(Request $request, string $origin): array
    {
        $this->emptyObject($request);
        return $this->reset->disconnect($origin, true);
    }
}
