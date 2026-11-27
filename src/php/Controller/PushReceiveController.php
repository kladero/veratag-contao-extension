<?php

declare(strict_types=1);

namespace VeraTag\Contao\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use VeraTag\Contao\Decoder\PushInstructionDecoder;
use VeraTag\Contao\Domain\PushCommand;
use VeraTag\Contao\Exception\InvalidPayload;
use VeraTag\Contao\Exception\UnsupportedPushInstruction;
use VeraTag\Contao\Repository\SettingsRepository;
use VeraTag\Contao\Service\PushInstructionApplier;
use VeraTag\Contao\Service\RendererSynchronizer;

final readonly class PushReceiveController
{
    public function __construct(
        private SettingsRepository $settings,
        private PushInstructionDecoder $decoder,
        private PushInstructionApplier $applier,
        private Connection $db,
        private RendererSynchronizer $renderers,
    ) {
    }

    #[Route('/veratag/v1/push-api/receive', name: 'veratag_contao_push_receive', defaults: ['_token_check' => false], methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $secret = $this->settings->pushSecret();
        if ($secret === null || !$this->settings->enabledPush()) {
            return $this->error('veratag_push_api_disabled', 'Push API receiving is disabled.', 403);
        }
        $authorization = $request->headers->get('Authorization');
        $expected = 'Bearer ' . $secret->exposeForOutboundAuthentication();
        if (!is_string($authorization) || !hash_equals($expected, $authorization)) {
            return $this->error('veratag_push_api_unauthorized', 'Invalid push API credential.', 401);
        }
        try {
            $command = $this->decoder->decode($request->getContent());
        } catch (UnsupportedPushInstruction $failure) {
            $this->log($failure->instruction, null, false, $failure->getMessage());
            return new JsonResponse(['ok' => false, 'instruction' => $failure->instruction, 'ref' => null,
                'message' => $failure->getMessage()], 400, ['Cache-Control' => 'no-store']);
        } catch (InvalidPayload $failure) {
            return $this->error('veratag_push_api_invalid_payload', $failure->getMessage(), 400);
        }

        $ref = $this->reference($command);
        try {
            $appliedRef = $this->applier->apply($command, $request->getSchemeAndHttpHost());
            // Renderer reconciliation follows the committed instruction. It
            // maintains a separate fetch status and never rolls back content.
            if ($command->instruction->value !== 'CHANNEL_DELETE' && $this->settings->pullKey() !== null) {
                $this->renderers->reconcileAfterContentChange();
            }
            $this->log($command->instruction->value, $appliedRef, true, null);
            $this->settings->saveValue('last_push_received', (object) ['utc' => gmdate('c')]);
            return new JsonResponse(['ok' => true, 'instruction' => $command->instruction->value,
                'ref' => $appliedRef], 200, ['Cache-Control' => 'no-store']);
        } catch (InvalidPayload $failure) {
            $this->log($command->instruction->value, $ref, false, $failure->getMessage());
            return new JsonResponse(['ok' => false, 'instruction' => $command->instruction->value,
                'ref' => $ref, 'message' => $failure->getMessage()], 400, ['Cache-Control' => 'no-store']);
        }
    }

    private function reference(PushCommand $command): ?string
    {
        foreach (['contentId', 'configurationRef', 'placementRef', 'textTemplateRef'] as $key) {
            $value = $command->data->{$key} ?? null;
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        $value = $command->data->content->contentId ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function log(string $instruction, ?string $ref, bool $success, ?string $error): void
    {
        $this->db->insert('tl_veratag_push_log', [
            'received_at' => gmdate('Y-m-d H:i:s'), 'instruction' => $instruction,
            'ref' => $ref, 'applied_successfully' => $success, 'error_message' => $error,
        ], ['applied_successfully' => Types::BOOLEAN]);
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(
            ['code' => $code, 'message' => $message, 'data' => ['status' => $status]],
            $status,
            ['Cache-Control' => 'no-store']
        );
    }
}
