<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Frontend;

use Authwerk\Typo3\Configuration\LoginContext;
use Authwerk\Typo3\Configuration\ProviderRepository;
use Authwerk\Typo3\Http\FrontendLoginEndpoint;
use Authwerk\Typo3\Http\FrontendPaths;
use Authwerk\Typo3\Http\ReturnUrl;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The login buttons of the providers available on the current site.
 */
final class LoginButtons
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly FrontendPaths $paths,
    ) {}

    /**
     * @return list<array{identifier: string, label: string, title: string, type: string, url: string, registerUrl: string}>
     */
    public function forRequest(ServerRequestInterface $request, ?string $returnUrl = null): array
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return [];
        }

        $returnUrl = ReturnUrl::sanitize($returnUrl ?? (string) $request->getUri()->withQuery(''), $request->getUri(), (string) $site->getBase());
        $buttons = [];
        foreach ($this->providers->forContext(LoginContext::Frontend) as $provider) {
            if (!FrontendLoginEndpoint::isAvailable($provider, $site)) {
                continue;
            }
            $buttons[] = [
                'identifier' => $provider->identifier,
                'label' => $provider->buttonLabel,
                'title' => $provider->title,
                'type' => $provider->type->value,
                'url' => $this->paths->url($request, $site, $provider, 'login', ['return_url' => $returnUrl]),
                'registerUrl' => $this->paths->url($request, $site, $provider, 'login', ['return_url' => $returnUrl, 'register' => '1']),
            ];
        }

        return $buttons;
    }
}
