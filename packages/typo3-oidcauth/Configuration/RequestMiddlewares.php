<?php

declare(strict_types=1);

use Sritterkh\OidcAuth\Http\BackendLoginCompletion;
use Sritterkh\OidcAuth\Http\BackendLoginEndpoint;
use Sritterkh\OidcAuth\Http\FrontendAccountEndpoint;
use Sritterkh\OidcAuth\Http\FrontendLoginCompletion;
use Sritterkh\OidcAuth\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuth\Http\SessionGuard;

return [
    'backend' => [
        'oidcauth/backend-login-endpoint' => [
            'target' => BackendLoginEndpoint::class,
            'after' => ['typo3/cms-core/normalized-params-attribute', 'typo3/cms-backend/https-redirector', 'typo3/cms-backend/locked-backend'],
            'before' => ['typo3/cms-backend/backend-routing'],
        ],
        'oidcauth/backend-session-guard' => [
            'target' => SessionGuard::class,
            'after' => ['typo3/cms-backend/authentication'],
            'before' => ['oidcauth/backend-login-completion'],
        ],
        'oidcauth/backend-login-completion' => [
            'target' => BackendLoginCompletion::class,
            'after' => ['typo3/cms-backend/authentication'],
            'before' => ['typo3/cms-backend/backend-module-validator'],
        ],
    ],
    'frontend' => [
        'oidcauth/frontend-login-endpoint' => [
            'target' => FrontendLoginEndpoint::class,
            'after' => ['typo3/cms-frontend/base-redirect-resolver'],
            'before' => ['typo3/cms-frontend/static-route-resolver', 'typo3/cms-frontend/authentication'],
        ],
        'oidcauth/frontend-session-guard' => [
            'target' => SessionGuard::class,
            'after' => ['typo3/cms-frontend/authentication'],
            'before' => ['oidcauth/frontend-login-completion'],
        ],
        'oidcauth/frontend-login-completion' => [
            'target' => FrontendLoginCompletion::class,
            'after' => ['typo3/cms-frontend/authentication'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
        'oidcauth/frontend-account-endpoint' => [
            'target' => FrontendAccountEndpoint::class,
            'after' => ['oidcauth/frontend-login-completion'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
    ],
];
