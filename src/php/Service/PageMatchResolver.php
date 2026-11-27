<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use Symfony\Component\HttpFoundation\Request;

final readonly class PageMatchResolver
{
    /** @return list<string> */
    public function candidates(Request $request): array
    {
        // The query string identifies a request, not a distinct disclosure page.
        // Include the application's public base path. Symfony's path info
        // excludes it, while the backend stores the visitor-facing URL.
        $path = $request->getBasePath() . $request->getPathInfo();
        if ($path === '') {
            $path = '/';
        }
        $base = $request->getSchemeAndHttpHost();
        $canonicalPath = rtrim($path, '/') ?: '/';
        $canonicalAbsolute = rtrim($base . $canonicalPath, '/');
        $urls = [$base . $path, $canonicalAbsolute, $canonicalAbsolute . '/',
            $canonicalPath, $canonicalPath === '/' ? '/' : $canonicalPath . '/'];
        return array_values(array_unique($urls));
    }
}
