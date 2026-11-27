<?php

declare(strict_types=1);

namespace VeraTag\Contao\Cron;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use DateTimeImmutable;
use DateTimeZone;
use VeraTag\Contao\Repository\SettingsRepository;
use VeraTag\Contao\Service\RendererSynchronizer;

#[AsCronJob('minutely')]
final readonly class RenderScriptCron
{
    public function __construct(private SettingsRepository $settings, private RendererSynchronizer $renderer)
    {
    }

    public function __invoke(): void
    {
        if ($this->settings->keyForBackend() === null) {
            return;
        }
        $value = $this->settings->value('next_renderer_due');
        if ($value !== null && (!isset($value->utc) || !is_string($value->utc))) {
            throw new \UnexpectedValueException('Next renderer due timestamp is invalid.');
        }
        if ($value === null || new DateTimeImmutable($value->utc, new DateTimeZone('UTC')) <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
            $this->renderer->run();
        }
    }
}
