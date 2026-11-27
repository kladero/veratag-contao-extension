<?php

declare(strict_types=1);

namespace VeraTag\Contao\Domain;

enum DisclosureLanguageMode: string
{
    case VisitorPreferred = 'visitor_preferred';
    case ServerPreferred = 'server_preferred';
}
