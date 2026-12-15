<?php

declare(strict_types=1);

use Authwerk\Typo3\Http\FrontendLoginCompletion;
use Authwerk\Typo3\Http\FrontendLoginEndpoint;

return [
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
    ],
];
