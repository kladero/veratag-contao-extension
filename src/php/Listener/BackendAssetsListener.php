<?php

declare(strict_types=1);

namespace VeraTag\Contao\Listener;

use Contao\CoreBundle\Routing\ScopeMatcher;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(KernelEvents::REQUEST)]
final readonly class BackendAssetsListener
{
    public function __construct(private ScopeMatcher $scopeMatcher)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->scopeMatcher->isBackendRequest($event->getRequest())) {
            return;
        }
        $GLOBALS['TL_CSS'][] = 'bundles/veratagcontao/backend-menu.css|static';
    }
}
