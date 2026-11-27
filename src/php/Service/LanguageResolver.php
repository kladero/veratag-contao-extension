<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use Symfony\Component\HttpFoundation\Request;
use VeraTag\Contao\Domain\DisclosureLanguageMode;
use VeraTag\Contao\Repository\SettingsRepository;

final readonly class LanguageResolver
{
    public function __construct(private SettingsRepository $settings)
    {
    }

    /** @return list<string> */
    public function candidates(Request $request): array
    {
        $language = $this->settings->language();
        if ($language === null) {
            return [];
        }
        if ($language->preferredMode === DisclosureLanguageMode::ServerPreferred) {
            return [$request->getLocale()];
        }
        $header = $request->headers->get('Accept-Language', '');
        $weighted = [];
        foreach (explode(',', $header) as $index => $section) {
            $parts = explode(';', trim($section));
            $name = trim($parts[0]);
            if (preg_match('/^[a-z]{1,8}(?:[-_][a-z0-9]{1,8})*$/iD', $name) !== 1) {
                continue;
            }
            $weight = 1.0;
            if (count($parts) > 1) {
                if (!preg_match('/^q=(0(?:\.[0-9]{1,3})?|1(?:\.0{1,3})?)$/D', trim($parts[1]), $match)) {
                    continue;
                }
                $weight = (float) $match[1];
            }
            if ($weight > 0.0) {
                $weighted[] = ['name' => $name, 'weight' => $weight, 'index' => $index];
            }
        }
        usort($weighted, static fn (array $a, array $b): int => ($b['weight'] <=> $a['weight']) ?: ($a['index'] <=> $b['index']));
        return array_values(array_unique(array_column($weighted, 'name')));
    }

    /** @param list<string> $preferred @param array<string,array<string,string>> $languages */
    public function select(array $preferred, array $languages, string $fallback): ?string
    {
        // Every item must have its channel fallback, even if the visitor's
        // first choice happens to be available. Otherwise a deployment can
        // serve an entry it cannot safely display in its configured language.
        $usableFallback = $this->match($fallback, $languages);
        if ($usableFallback === null) {
            return null;
        }
        foreach ($preferred as $candidate) {
            $selected = $this->match($candidate, $languages);
            if ($selected !== null) {
                return $selected;
            }
        }
        return $usableFallback;
    }

    /** @param array<string,array<string,string>> $languages */
    private function match(string $candidate, array $languages): ?string
    {
        $parts = preg_split('/[-_]/', $candidate);
        if (!is_array($parts) || $parts === [] || $parts[0] === '') {
            return null;
        }
        foreach (array_unique([$candidate, $parts[0]]) as $requested) {
            foreach ($languages as $key => $slots) {
                if (
                    strcasecmp(str_replace('_', '-', $key), str_replace('_', '-', $requested)) === 0
                    && self::complete($slots)
                ) {
                    return $key;
                }
            }
        }
        return null;
    }

    /** @param array<string,string> $slots */
    private static function complete(array $slots): bool
    {
        foreach (['disclosure_acronym', 'disclosure_label', 'disclosure_message'] as $name) {
            if (!isset($slots[$name]) || trim($slots[$name]) === '') {
                return false;
            }
        }
        return true;
    }
}
