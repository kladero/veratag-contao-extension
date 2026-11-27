<?php

declare(strict_types=1);

namespace VeraTag\Contao\Decoder;

use JsonException;
use stdClass;
use VeraTag\Contao\Exception\InvalidPayload;

final readonly class JsonDecoder
{
    public function parseObject(string $json): stdClass
    {
        try {
            // Native JSON data is unknown until the object boundary verifies its shape.
            $native = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidPayload('Invalid JSON body: ' . $exception->getMessage(), previous: $exception);
        }
        return $this->objectFromNative($native);
    }

    /** @return list<mixed> */
    public function parseArray(string $json): array
    {
        try {
            // A list remains distinct from a JSON object, including when it is empty.
            $native = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidPayload('Invalid JSON list: ' . $exception->getMessage(), previous: $exception);
        }
        if (!is_array($native) || !array_is_list($native)) {
            throw new InvalidPayload('A JSON list is required.');
        }
        return $native;
    }

    /** Native data is untyped at the JSON parsing boundary. */
    public function objectFromNative(mixed $native): stdClass
    {
        if (!$native instanceof stdClass) {
            throw new InvalidPayload('A JSON object is required.');
        }
        return $native;
    }

    public function encodeInlineHtmlJson(stdClass $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    public function encodeObject(stdClass $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
