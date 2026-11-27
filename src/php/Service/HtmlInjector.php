<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

final readonly class HtmlInjector
{
    /** @param array<string,mixed> $payload @param list<string> $scripts */
    public function inject(string $html, array $payload, array $scripts): string
    {
        if (str_contains($html, 'id="disclosure-data"')) {
            return $html;
        }
        $head = stripos($html, '</head>');
        $body = stripos($html, '</body>');
        if ($head === false || $body === false || $body < $head) {
            return $html;
        }
        $data = json_encode($payload, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $injected = substr_replace($html, '<script type="application/json" id="disclosure-data">' . $data . "</script>
", $head, 0);
        $tags = '';
        foreach ($scripts as $url) {
            $tags .= '<script defer src="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>' . "
";
        }
        $newBody = strripos($injected, '</body>');
        if ($newBody === false) {
            return $html;
        }
        return substr_replace($injected, $tags, $newBody, 0);
    }
}
