<?php

declare(strict_types=1);

use Sritterkh\OidcAuth\Controller\BackendAccountController;

return [
    'oidcauth_step_up' => [
        'path' => '/oidcauth/step-up',
        'target' => BackendAccountController::class . '::stepUpAction',
    ],
    'oidcauth_account_action' => [
        'path' => '/oidcauth/account-action',
        'target' => BackendAccountController::class . '::accountActionAction',
    ],
    'oidcauth_continue' => [
        'path' => '/oidcauth/continue',
        'target' => BackendAccountController::class . '::continueAction',
    ],
];
