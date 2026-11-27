<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use Doctrine\DBAL\Connection;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use VeraTag\Contao\Decoder\JsonDecoder;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Repository\DisclosureRepository;
use VeraTag\Contao\Repository\SettingsRepository;

final readonly class DisclosurePayloadBuilder
{
    public function __construct(
        private Connection $db,
        private DisclosureRepository $disclosures,
        private SettingsRepository $settings,
        private JsonDecoder $json,
        private PageMatchResolver $pages,
        private LanguageResolver $languages,
        private RendererSynchronizer $renderers,
        private PlacementParameterResolver $parameters,
    ) {
    }

    /** @return array{payload:array<string,mixed>,scripts:list<string>}|null */
    public function forRequest(Request $request): ?array
    {
        $languageSettings = $this->settings->language();
        if ($languageSettings === null) {
            return null;
        }
        $entries = [];
        $scripts = [];
        $preferred = $this->languages->candidates($request);
        foreach ($this->disclosures->forPageCandidates($this->pages->candidates($request)) as $page) {
            if (!isset($page->content) || !is_array($page->content)) {
                throw new InvalidPayload('Stored page content list is invalid.');
            }
            foreach ($page->content as $item) {
                if (
                    !is_array($item) || !in_array($item['should_disclose'], [true, 1, '1'], true) || !is_string($item['configuration_ref'])
                    || !is_string($item['disclosure_type']) || trim($item['disclosure_type']) === ''
                ) {
                    continue;
                }
                $config = $this->db->fetchAssociative('SELECT * FROM tl_veratag_configuration WHERE ref = ?', [$item['configuration_ref']]);
                if ($config === false) {
                    continue;
                }
                $rawSlots = $this->json->parseObject($this->requiredString($config, 'slots_json'));
                $slots = $this->resolveSlots($rawSlots);
                $selected = $this->languages->select($preferred, $slots, $languageSettings->fallbackLanguageBcp47->value);
                if ($selected === null) {
                    continue;
                }
                $selectedSlots = $slots[$selected];
                $refs = $this->json->parseArray($this->requiredString($config, 'placement_refs_json'));
                $placed = [];
                foreach ($refs as $ref) {
                    if (!is_string($ref)) {
                        throw new InvalidPayload('A placement reference must be a string.');
                    }
                    $row = $this->db->fetchAssociative('SELECT * FROM tl_veratag_placement WHERE ref = ?', [$ref]);
                    if ($row === false) {
                        continue;
                    }
                    $bindings = $this->json->parseObject($this->requiredString($row, 'slot_bindings_json'));
                    $params = $this->json->parseObject($this->requiredString($row, 'params_json'));
                    $resolvedParams = $this->parameters->apply($params, $bindings, $selectedSlots);
                    if ($resolvedParams === null) {
                        continue;
                    }
                    $file = $this->requiredString($row, 'render_file');
                    $version = $this->requiredString($row, 'render_version');
                    $renderer = $this->db->fetchAssociative('SELECT * FROM tl_veratag_renderer WHERE file_name = ?', [$file]);
                    if (
                        $renderer === false || $renderer['required_version'] !== $version
                        || !$this->renderers->isValidCachedFile($file, $renderer)
                    ) {
                        continue;
                    }
                    $placed[] = [
                        'placementName' => $this->requiredString($row, 'name'),
                        'placementConfigSchema' => [
                            'schemaName' => $this->requiredString($row, 'schema_name'),
                            'schemaVersion' => $this->requiredString($row, 'schema_version'),
                        ],
                        'params' => $resolvedParams,
                    ];
                    $scripts[$file] = $request->getBasePath() . $this->renderers->publicUrl($file, $version);
                }
                if ($placed === []) {
                    continue;
                }
                $entries[] = [
                    'contentIdentification' => [
                        'contentId' => $this->requiredString($item, 'content_id'),
                        'contentType' => $this->requiredString($item, 'content_type'),
                        'contentHtmlTag' => $this->requiredString($item, 'html_tag'),
                    ],
                    'disclosure' => [
                        'type' => $this->requiredString($item, 'disclosure_type'),
                        'disclosureInformation' => [
                            'disclosureAcronym' => $selectedSlots['disclosure_acronym'],
                            'disclosureLabel' => $selectedSlots['disclosure_label'],
                            'disclosureGeneralMessage' => $selectedSlots['disclosure_message'],
                            'disclosureLanguage' => $selected,
                        ],
                        'disclosurePlacements' => $placed,
                    ],
                ];
            }
        }
        if ($entries === []) {
            return null;
        }
        return ['payload' => ['site' => $request->getSchemeAndHttpHost() . $request->getBasePath(),
            'page' => $request->getSchemeAndHttpHost() . $request->getRequestUri(), 'contentRecords' => $entries],
            'scripts' => array_values($scripts)];
    }

    /** @return array<string,array<string,string>> */
    private function resolveSlots(stdClass $raw): array
    {
        $languages = [];
        foreach (get_object_vars($raw) as $key => $byLanguage) {
            if (!$byLanguage instanceof stdClass) {
                throw new InvalidPayload('Configuration slot languages must be an object.');
            }
            foreach (get_object_vars($byLanguage) as $lang => $value) {
                if (!$value instanceof stdClass) {
                    throw new InvalidPayload('Configuration slot value must be an object.');
                }
                $text = null;
                if (isset($value->custom) && is_string($value->custom)) {
                    $text = $value->custom;
                } elseif (isset($value->templateRef) && is_string($value->templateRef)) {
                    $template = $this->db->fetchOne('SELECT texts_json FROM tl_veratag_text_template WHERE ref = ?', [$value->templateRef]);
                    if (is_string($template)) {
                        $texts = $this->json->parseObject($template);
                        $candidate = get_object_vars($texts)[$lang] ?? null;
                        if (is_string($candidate)) {
                            $text = $candidate;
                        }
                    }
                }
                if ($text !== null) {
                    $languages[$lang][$key] = $text;
                }
            }
        }
        return $languages;
    }

    /** @param array<string,mixed> $row */
    private function requiredString(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value)) {
            throw new InvalidPayload('Stored field ' . $key . ' must be a string.');
        }
        return $value;
    }
}
