<?php

declare(strict_types=1);

namespace VeraTag\Contao\Domain;

final readonly class DisclosureSnapshot
{
    /** @param list<\stdClass> $pages */
    public function __construct(
        public \stdClass $channel,
        public \stdClass $configurations,
        public \stdClass $placements,
        public \stdClass $textTemplates,
        public array $pages,
    ) {
    }
}
