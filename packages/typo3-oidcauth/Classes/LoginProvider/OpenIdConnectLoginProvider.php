<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuth\LoginProvider;

use LogicException;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuth\Configuration\LoginContext;
use Sritterkh\OidcAuth\Configuration\ProviderRepository;
use TYPO3\CMS\Backend\LoginProvider\LoginProviderInterface;
use TYPO3\CMS\Core\Routing\BackendEntryPointResolver;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\CMS\Fluid\View\FluidViewAdapter;

/**
 * Offers the backend providers on TYPO3's login screen, next to (or instead of) the password login.
 */
final class OpenIdConnectLoginProvider implements LoginProviderInterface
{
    public const IDENTIFIER = 'oidcauth';

    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly BackendEntryPointResolver $entryPoint,
    ) {}

    public function modifyView(ServerRequestInterface $request, ViewInterface $view): string
    {
        if ($view instanceof FluidViewAdapter) {
            $paths = $view->getRenderingContext()->getTemplatePaths();
            $paths->setTemplateRootPaths([...$paths->getTemplateRootPaths(), GeneralUtility::getFileAbsFileName('EXT:oidcauth/Resources/Private/Templates')]);
        }

        $buttons = [];
        foreach ($this->providers->forContext(LoginContext::Backend) as $provider) {
            $buttons[] = [
                'identifier' => $provider->identifier,
                'label' => $provider->buttonLabel,
                'url' => (string) $this->entryPoint->getUriFromRequest($request, '/oidcauth/' . $provider->identifier . '/login'),
            ];
        }
        $error = $request->getQueryParams()['oidcauth_error'] ?? null;

        $view->assignMultiple([
            'oidcauthProviders' => $buttons,
            'oidcauthError' => \is_string($error) && preg_match('/^[a-z_.]{1,64}$/', $error) === 1 ? $error : null,
        ]);

        return 'Backend/Login';
    }

    /**
     * TYPO3 13 declares this method in the interface; it is never called there because modifyView() exists, and it
     * no longer exists in TYPO3 14.
     *
     * @codeCoverageIgnore
     */
    public function render(mixed $view, mixed $pageRenderer, mixed $loginController): void
    {
        throw new LogicException('TYPO3 calls modifyView() for this login provider.', 1765790000);
    }
}
