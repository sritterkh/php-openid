<?php

declare(strict_types=1);

namespace Authwerk\Typo3\ViewHelpers\Account;

use Authwerk\Typo3\StepUp\StepUp;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * The URL of an account action at the provider of the session (Keycloak, Bare.ID); empty if not supported.
 *
 * ```html
 * <f:variable name="url" value="{authwerk:account.actionUrl(name: 'UPDATE_PASSWORD')}" />
 * <f:if condition="{url}"><a href="{url}">Change password</a></f:if>
 * ```
 *
 * Common actions: UPDATE_PASSWORD, CONFIGURE_TOTP, webauthn-register, webauthn-register-passwordless,
 * UPDATE_PROFILE, UPDATE_EMAIL, delete_account. Afterwards, the return URL receives "authwerk_action" and
 * "authwerk_action_status" (success, cancelled, error).
 */
final class ActionUrlViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly StepUp $stepUp) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('name', 'string', 'The action, e.g. UPDATE_PASSWORD', true);
        $this->registerArgument('returnUrl', 'string', 'Where to go afterwards (same host only); default: the current page');
    }

    public function render(): string
    {
        $request = $this->renderingContext->hasAttribute(ServerRequestInterface::class) ? $this->renderingContext->getAttribute(ServerRequestInterface::class) : null;
        $name = $this->arguments['name'] ?? null;
        if ($request === null || !\is_string($name)) {
            return '';
        }
        $returnUrl = \is_string($this->arguments['returnUrl'] ?? null) ? $this->arguments['returnUrl'] : (string) $request->getUri()->withQuery('');

        return $this->stepUp->accountActionUrl($request, $name, $returnUrl) ?? '';
    }
}
