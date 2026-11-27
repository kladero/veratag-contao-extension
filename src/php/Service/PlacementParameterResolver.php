<?php

declare(strict_types=1);

namespace VeraTag\Contao\Service;

use stdClass;
use VeraTag\Contao\Exception\InvalidPayload;

/** Resolves slot bindings in JSON objects and arrays while preserving their structure. */
final readonly class PlacementParameterResolver
{
    /** @param array<string,string> $slots */
    public function apply(stdClass $parameters, stdClass $bindings, array $slots): ?stdClass
    {
        $resolved = $parameters;
        foreach (get_object_vars($bindings) as $path => $slotName) {
            if (!is_string($slotName)) {
                throw new InvalidPayload('A placement slot binding must name a string slot.');
            }
            if (!isset($slots[$slotName]) || trim($slots[$slotName]) === '') {
                return null;
            }
            $updated = $this->setPath($resolved, explode('.', $path), $slots[$slotName]);
            if (!$updated instanceof stdClass) {
                return null;
            }
            $resolved = $updated;
        }
        return $resolved;
    }

    /** @param list<string> $segments */
    private function setPath(stdClass|array $node, array $segments, string $value): stdClass|array|null
    {
        $segment = array_shift($segments);
        if (!is_string($segment) || $segment === '' || str_contains($segment, '/')) {
            return null;
        }
        if ($node instanceof stdClass) {
            $updated = clone $node;
            if ($segments === []) {
                $updated->{$segment} = $value;
                return $updated;
            }
            $child = $updated->{$segment} ?? null;
            if ($child === null) {
                $child = $this->newContainer($segments[0]);
            }
            if (!$child instanceof stdClass && !is_array($child)) {
                return null;
            }
            $next = $this->setPath($child, $segments, $value);
            if ($next === null) {
                return null;
            }
            $updated->{$segment} = $next;
            return $updated;
        }
        if (!array_is_list($node) || !ctype_digit($segment) || strlen($segment) > 9) {
            return null;
        }
        $index = (int) $segment;
        if ($index > count($node)) {
            return null;
        }
        if ($segments === []) {
            $node[$index] = $value;
            return $node;
        }
        $child = $node[$index] ?? null;
        if ($child === null) {
            $child = $this->newContainer($segments[0]);
        }
        if (!$child instanceof stdClass && !is_array($child)) {
            return null;
        }
        $next = $this->setPath($child, $segments, $value);
        if ($next === null) {
            return null;
        }
        $node[$index] = $next;
        return $node;
    }

    private function newContainer(string $nextSegment): stdClass|array
    {
        return $nextSegment === '0' ? [] : new stdClass();
    }
}
