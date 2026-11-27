<?php

declare(strict_types=1);

namespace VeraTag\Contao\Decoder;

use stdClass;
use VeraTag\Contao\Domain\PushCommand;
use VeraTag\Contao\Domain\PushInstruction;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Exception\UnsupportedPushInstruction;

final readonly class PushInstructionDecoder
{
    public function __construct(private JsonDecoder $json)
    {
    }

    public function decode(string $requestBody): PushCommand
    {
        $request = $this->json->parseObject($requestBody);
        if (
            !isset($request->instruction) || !is_string($request->instruction) || trim($request->instruction) === ''
            || !property_exists($request, 'data') || !$request->data instanceof stdClass
        ) {
            throw new InvalidPayload('Push payload must contain string instruction and object data.');
        }
        // The log schema stores instructions in a bounded 64-byte column.
        if (strlen(trim($request->instruction)) > 64) {
            throw new InvalidPayload('Push instruction exceeds the supported length.');
        }
        $instruction = PushInstruction::tryFrom(trim($request->instruction));
        if ($instruction === null) {
            throw new UnsupportedPushInstruction(trim($request->instruction));
        }
        return new PushCommand($instruction, $request->data);
    }
}
