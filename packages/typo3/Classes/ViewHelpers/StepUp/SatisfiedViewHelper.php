<?php

declare(strict_types=1);

namespace Authwerk\Typo3\ViewHelpers\StepUp;

use Authwerk\Typo3\StepUp\StepUp;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Whether the session's authentication meets a requirement, e.g. {authwerk:stepUp.satisfied(acr: 'phr', maxAge: 600)}.
 */
final class SatisfiedViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly StepUp $stepUp) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('acr', 'string', 'Required acr values, separated by spaces (one must be achieved)', false, '');
        $this->registerArgument('maxAge', 'int', 'Maximum age of the authentication in seconds');
    }

    public function render(): bool
    {
        $request = $this->renderingContext->hasAttribute(ServerRequestInterface::class) ? $this->renderingContext->getAttribute(ServerRequestInterface::class) : null;
        $requirement = Requirement::fromArguments($this->arguments);

        return $request !== null && $requirement !== null && $this->stepUp->isSatisfied($request, $requirement);
    }
}
