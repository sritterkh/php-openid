<?php

declare(strict_types=1);

use Authwerk\Typo3\Http\BackendLoginCompletion;
use Authwerk\Typo3\Http\BackendLoginEndpoint;
use Authwerk\Typo3\Http\FrontendAccountEndpoint;
use Authwerk\Typo3\Http\FrontendLoginCompletion;
use Authwerk\Typo3\Http\FrontendLoginEndpoint;

return [
    'backend' => [
        'authwerk/backend-login-endpoint' => [
            'target' => BackendLoginEndpoint::class,
            'after' => ['typo3/cms-core/normalized-params-attribute', 'typo3/cms-backend/https-redirector', 'typo3/cms-backend/locked-backend'],
            'before' => ['typo3/cms-backend/backend-routing'],
        ],
        'authwerk/backend-login-completion' => [
            'target' => BackendLoginCompletion::class,
            'after' => ['typo3/cms-backend/authentication'],
            'before' => ['typo3/cms-backend/backend-module-validator'],
        ],
    ],
    'frontend' => [
        'authwerk/frontend-login-endpoint' => [
            'target' => FrontendLoginEndpoint::class,
            'after' => ['typo3/cms-frontend/base-redirect-resolver'],
            'before' => ['typo3/cms-frontend/static-route-resolver', 'typo3/cms-frontend/authentication'],
        ],
        'authwerk/frontend-login-completion' => [
            'target' => FrontendLoginCompletion::class,
            'after' => ['typo3/cms-frontend/authentication'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
        'authwerk/frontend-account-endpoint' => [
            'target' => FrontendAccountEndpoint::class,
            'after' => ['authwerk/frontend-login-completion'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
    ],
];
