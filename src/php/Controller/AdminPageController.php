<?php

declare(strict_types=1);

namespace VeraTag\Contao\Controller;

use Contao\CoreBundle\Controller\Backend\AbstractBackendController;
use Contao\CoreBundle\Exception\AccessDeniedException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use VeraTag\Contao\Bootstrap\GeneratedBuildConfig;
use VeraTag\Contao\Repository\SettingsRepository;

final class AdminPageController extends AbstractBackendController
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        private readonly string $csrfTokenName,
        private readonly UrlGeneratorInterface $router,
        private readonly SettingsRepository $settings,
        private readonly \Symfony\Component\HttpFoundation\RequestStack $requests,
        private readonly \Symfony\Bundle\SecurityBundle\Security $security
    ) {
    }

    private function requestLocale(): string
    {
        $request = $this->requests->getCurrentRequest();
        if ($request === null) {
            throw new \LogicException('No active Contao request.');
        }
        return $request->getLocale();
    }

    private function userIdentifier(): string
    {
        $user = $this->security->getUser();
        if ($user === null) {
            throw new AccessDeniedException('A Contao administrator session is required.');
        }
        return $user->getUserIdentifier();
    }

    #[Route('%contao.backend.route_prefix%/veratag', name: 'veratag_contao_admin', defaults: ['_scope' => 'backend'], methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        if (!$this->authorization->isGranted('ROLE_ADMIN')) {
            throw new AccessDeniedException('Only Contao administrators may manage vera[tag].');
        }
        $page = $request->query->get('page', 'general');
        if (!is_string($page) || !in_array($page, ['general', 'disclosures', 'synchronization', 'settings'], true)) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Unknown vera[tag] admin page.');
        }
        $assets = $request->getBasePath() . '/bundles/veratagcontao/';
        $bootstrap = [
            'cmsDisplayName' => 'Contao', 'extensionKind' => 'extension', 'currentPage' => $page,
            'restApiBaseUrl' => $this->router->generate('veratag_contao_api', ['resource' => 'settings'], UrlGeneratorInterface::ABSOLUTE_URL),
            'authentication' => ['headerName' => 'X-Veratag-Request-Token',
                'token' => $this->csrfTokens->getToken($this->csrfTokenName)->getValue()],
            'assetBaseUrl' => $assets,
            'userLanguage' => $this->requestLocale(),
            'currentUserDisplayName' => $this->userIdentifier(),
            'channelDashboardUrl' => GeneratedBuildConfig::DASHBOARD_BASE_URL,
            'settingsPageUrl' => $this->router->generate('veratag_contao_admin', ['page' => 'settings']),
            'iconsBaseUrl' => $assets . 'icons/',
            'wordmarkUrl' => $assets . 'logos/veratag/vera-tag-wordmark.svg',
            'statusIcons' => ['failure' => $assets . 'icons/l/circle-x.svg',
                'success' => $assets . 'icons/l/circle-check-big.svg'],
            'formIcons' => ['selectChevron' => $assets . 'icons/l/chevron-down.svg',
                'server' => $assets . 'icons/l/server.svg',
                'userRound' => $assets . 'icons/l/user-round.svg'],
        ];
        $bootstrap['restApiBaseUrl'] = substr($bootstrap['restApiBaseUrl'], 0, -strlen('settings'));
        $configJson = json_encode($bootstrap, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        // render() adds the backend context that the "@Contao/be_main" layout needs (title, menu, user, tokens).
        return $this->render('@VeraTagContao/backend.html.twig', [
            'title' => 'vera[tag]',
            'headline' => 'vera[tag]',
            'veratag_config' => $configJson,
        ]);
    }
}
