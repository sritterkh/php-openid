<?php

declare(strict_types=1);

use Sritterkh\OidcAuth\Controller\ProviderModuleController;

return [
    'oidcauth_providers' => [
        'parent' => 'system',
        'access' => 'admin',
        'workspaces' => 'live',
        'path' => '/module/system/oidcauth',
        'iconIdentifier' => 'oidcauth-module',
        'labels' => 'LLL:EXT:oidcauth/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => ['target' => ProviderModuleController::class . '::indexAction'],
            'new' => ['target' => ProviderModuleController::class . '::newAction'],
            'show' => ['target' => ProviderModuleController::class . '::showAction'],
        ],
    ],
];
