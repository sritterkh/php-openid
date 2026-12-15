<?php

declare(strict_types=1);

use Authwerk\Typo3\Controller\ProviderModuleController;

return [
    'authwerk_providers' => [
        'parent' => 'system',
        'access' => 'admin',
        'workspaces' => 'live',
        'path' => '/module/system/authwerk',
        'iconIdentifier' => 'authwerk-module',
        'labels' => 'LLL:EXT:authwerk/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => ['target' => ProviderModuleController::class . '::indexAction'],
            'new' => ['target' => ProviderModuleController::class . '::newAction'],
            'show' => ['target' => ProviderModuleController::class . '::showAction'],
        ],
    ],
];
