<?php

declare(strict_types=1);

namespace VeraTag\Contao\Cron;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use DateTimeImmutable;
use DateTimeZone;
use VeraTag\Contao\Repository\SettingsRepository;
use VeraTag\Contao\Service\PullSynchronizer;

#[AsCronJob('minutely')]
final readonly class PullCron
{
    public function __construct(private SettingsRepository $settings, private PullSynchronizer $synchronizer)
    {
    }

    public function __invoke(): void
    {
        $due = $this->settings->nextPullDue();
        if ($due !== null && $due <= new DateTimeImmutable('now', new DateTimeZone('UTC')) && $this->settings->keyForBackend() !== null) {
            $this->synchronizer->run();
        }
    }
}
