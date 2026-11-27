<?php

declare(strict_types=1);

namespace VeraTag\Contao\Listener;

use Contao\CoreBundle\Event\ContaoCoreEvents;
use Contao\CoreBundle\Event\MenuEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AsEventListener(ContaoCoreEvents::BACKEND_MENU_BUILD, priority: -255)]
final readonly class BackendMenuListener
{
    public function __construct(private RequestStack $requests, private UrlGeneratorInterface $router)
    {
    }

    public function __invoke(MenuEvent $event): void
    {
        $tree = $event->getTree();
        if ($tree->getName() !== 'mainMenu') {
            return;
        }
        $content = $tree->getChild('content');
        if ($content === null) {
            throw new \LogicException('Contao content menu is unavailable.');
        }
        $request = $this->requests->getCurrentRequest();
        $node = $event->getFactory()->createItem('veratag', ['route' => 'veratag_contao_admin'])
            ->setLabel('vera[tag]')
            ->setLinkAttribute('title', 'vera[tag] disclosures')
            ->setLinkAttribute('class', 'veratag-backend-menu-entry')
            ->setCurrent($request?->attributes->get('_route') === 'veratag_contao_admin');
        // Native submenu links select the shared application's four pages.
        foreach (
            ['general' => 'General', 'disclosures' => 'Content',
            'synchronization' => 'Synchronization', 'settings' => 'Settings'] as $page => $label
        ) {
            $item = $event->getFactory()->createItem('veratag-' . $page)
                ->setUri($this->router->generate('veratag_contao_admin', ['page' => $page]))
                ->setLabel($label)
                ->setCurrent($request?->attributes->get('_route') === 'veratag_contao_admin'
                    && $request->query->get('page', 'general') === $page);
            $node->addChild($item);
        }
        $content->addChild($node);
    }
}
