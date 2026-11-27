<?php

declare(strict_types=1);

namespace VeraTag\Contao\Domain;

final readonly class LanguageSettings
{
    public function __construct(
        public DisclosureLanguageMode $preferredMode,
        public SupportedLanguage $fallbackLanguageBcp47,
        public bool $hasBeenSynced,
    ) {
    }
}
