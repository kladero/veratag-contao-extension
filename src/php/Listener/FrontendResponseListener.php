<?php

declare(strict_types=1);

namespace VeraTag\Contao\Listener;

use Contao\CoreBundle\Routing\ScopeMatcher;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use VeraTag\Contao\Service\DisclosurePayloadBuilder;
use VeraTag\Contao\Service\HtmlInjector;

#[AsEventListener(event: KernelEvents::RESPONSE, priority: 1)]
final readonly class FrontendResponseListener
{
    public function __construct(
        private DisclosurePayloadBuilder $builder,
        private HtmlInjector $injector,
        private ScopeMatcher $scopeMatcher
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();
        if (!$this->scopeMatcher->isFrontendRequest($request)) {
            return;
        }
        $response = $event->getResponse();
        $path = $request->getPathInfo();
        if (
            !$request->isMethod('GET') || $response instanceof StreamedResponse
            || $response->getStatusCode() !== Response::HTTP_OK
            || str_starts_with($path, '/contao') || str_starts_with($path, '/veratag/')
            || str_starts_with($path, '/bundles/') || str_starts_with($path, '/assets/')
            || !str_contains(strtolower($response->headers->get('Content-Type', '')), 'text/html')
            || $response->getContent() === false
        ) {
            return;
        }
        $data = $this->builder->forRequest($request);
        if ($data === null) {
            return;
        }
        $html = $this->injector->inject($response->getContent(), $data['payload'], $data['scripts']);
        if ($html === $response->getContent()) {
            return;
        }
        $response->setContent($html);
        // Visitor-language output is response-specific; shared caches must not reuse it.
        $response->headers->remove('ETag');
        $response->headers->remove('Last-Modified');
        $response->headers->remove('Content-Length');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Vary', 'Accept-Language', false);
    }
}
