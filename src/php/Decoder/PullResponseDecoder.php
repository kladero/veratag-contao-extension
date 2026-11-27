<?php

declare(strict_types=1);

namespace VeraTag\Contao\Decoder;

use stdClass;
use VeraTag\Contao\Domain\DisclosureSnapshot;
use VeraTag\Contao\Exception\InvalidPayload;

final readonly class PullResponseDecoder
{
    public function __construct(private JsonDecoder $json)
    {
    }

    public function decode(string $responseBody): DisclosureSnapshot
    {
        $root = $this->json->parseObject($responseBody);
        foreach (['channelDetails', 'configurations', 'placements', 'textTemplates'] as $field) {
            if (!property_exists($root, $field) || !$root->{$field} instanceof stdClass) {
                throw new InvalidPayload('Snapshot field ' . $field . ' must be an object.');
            }
        }
        if (!property_exists($root, 'pages') || !is_array($root->pages)) {
            throw new InvalidPayload('Snapshot pages must be a list.');
        }
        $pages = [];
        foreach ($root->pages as $page) {
            if (
                !$page instanceof stdClass || !property_exists($page, 'pageUrl') || !is_string($page->pageUrl)
                || !$this->validStoredPageUrl($page->pageUrl)
                || !property_exists($page, 'content') || !is_array($page->content)
            ) {
                throw new InvalidPayload('Every snapshot page requires a valid URL and content list.');
            }
            foreach ($page->content as $entry) {
                if (!$entry instanceof stdClass) {
                    throw new InvalidPayload('Every content entry must be an object.');
                }
                foreach (['contentId', 'contentType', 'contentHtmlTag'] as $required) {
                    if (!property_exists($entry, $required) || !is_string($entry->{$required})) {
                        throw new InvalidPayload('Content field ' . $required . ' must be a string.');
                    }
                }
                foreach (['configurationRef', 'disclosureType'] as $nullable) {
                    if (!property_exists($entry, $nullable) || !is_string($entry->{$nullable}) && $entry->{$nullable} !== null) {
                        throw new InvalidPayload('Content field ' . $nullable . ' must be nullable string.');
                    }
                }
                if (!property_exists($entry, 'shouldBeDisclosed') || !is_bool($entry->shouldBeDisclosed) && $entry->shouldBeDisclosed !== null) {
                    throw new InvalidPayload('Content shouldBeDisclosed must be nullable boolean.');
                }
                if (!property_exists($entry, 'issues') || !is_array($entry->issues)) {
                    throw new InvalidPayload('Content issues must be a list.');
                }
            }
            $pages[] = $page;
        }
        return new DisclosureSnapshot($root->channelDetails, $root->configurations, $root->placements, $root->textTemplates, $pages);
    }

    private function validStoredPageUrl(string $url): bool
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts) && isset($parts['scheme'], $parts['host'])
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && is_string($parts['host']) && $parts['host'] !== '';
    }
}
