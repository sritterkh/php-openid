<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Tests\Functional\Fixtures\Extensions\AuthwerkTest;

use Authwerk\Typo3\StepUp\StepUp;
use Authwerk\Typo3\StepUp\StepUpRequirement;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * Exposes the step-up API for the current backend session (public route; the session is still resolved).
 */
#[AsController]
final class LinksController
{
    public function __construct(private readonly StepUp $stepUp) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $requirement = new StepUpRequirement(['phr']);

        return new JsonResponse([
            'satisfied' => $this->stepUp->isSatisfied($request, $requirement),
            'stepUp' => $this->stepUp->url($request, $requirement, 'https://website.test/typo3/done'),
            'action' => $this->stepUp->accountActionUrl($request, 'UPDATE_PASSWORD', 'https://website.test/typo3/done'),
            'acr' => $this->stepUp->state($request)?->acr,
        ]);
    }
}
