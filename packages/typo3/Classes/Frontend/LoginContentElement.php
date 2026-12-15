<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Frontend;

use Authwerk\Typo3\Configuration\LoginContext;
use Authwerk\Typo3\Session\SessionStore;
use Authwerk\Typo3\StepUp\StepUp;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Renders the content element "authwerk_login": login buttons, or the account actions and logout for logged-in
 * users. Templates can be overridden with the TypoScript settings templateRootPaths, partialRootPaths, layoutRootPaths.
 */
final class LoginContentElement
{
    private ?ContentObjectRenderer $cObj = null;

    public function __construct(
        private readonly LoginButtons $buttons,
        private readonly SessionStore $sessions,
        private readonly StepUp $stepUp,
        private readonly ViewFactoryInterface $viewFactory,
    ) {}

    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }

    /**
     * @param array<array-key, mixed> $configuration
     */
    #[AsAllowedCallable]
    public function render(string $content, array $configuration, ServerRequestInterface $request): string
    {
        $paths = static fn(string $key, string $default): array => [0 => $default] + (\is_array($configuration[$key . '.'] ?? null) ? array_filter($configuration[$key . '.'], static fn(mixed $path): bool => \is_string($path) && $path !== '') : []);
        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: $paths('templateRootPaths', 'EXT:authwerk/Resources/Private/Templates/Frontend'),
            partialRootPaths: $paths('partialRootPaths', 'EXT:authwerk/Resources/Private/Partials/Frontend'),
            layoutRootPaths: $paths('layoutRootPaths', 'EXT:authwerk/Resources/Private/Layouts/Frontend'),
            request: $request,
        ));

        $loggedIn = $this->sessions->userUid($request, LoginContext::Frontend) > 0;
        $currentPage = (string) $request->getUri()->withQuery('');
        $actions = [];
        if ($loggedIn && $this->stepUp->supportsAccountActions($request)) {
            foreach (['UPDATE_PASSWORD' => 'updatePassword', 'webauthn-register-passwordless' => 'registerPasskey', 'CONFIGURE_TOTP' => 'configureTotp', 'UPDATE_PROFILE' => 'updateProfile'] as $action => $label) {
                $actions[] = ['name' => $action, 'label' => $label, 'url' => $this->stepUp->accountActionUrl($request, $action, $currentPage)];
            }
        }
        $query = $request->getQueryParams();

        $view->assignMultiple([
            'data' => $this->cObj?->data ?? [],
            'loggedIn' => $loggedIn,
            'providers' => $loggedIn ? [] : $this->buttons->forRequest($request),
            'actions' => $actions,
            'logoutUrl' => $currentPage . '?logintype=logout',
            'error' => \is_string($query['authwerk_error'] ?? null) && preg_match('/^[a-z_.]{1,64}$/', $query['authwerk_error']) === 1 ? $query['authwerk_error'] : null,
            'actionStatus' => \is_string($query['authwerk_action_status'] ?? null) && \in_array($query['authwerk_action_status'], ['success', 'cancelled', 'error'], true) ? $query['authwerk_action_status'] : null,
        ]);

        return $view->render('Login');
    }
}
