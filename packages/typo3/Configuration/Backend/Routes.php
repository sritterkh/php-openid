<?php

declare(strict_types=1);

use Authwerk\Typo3\Controller\BackendAccountController;

return [
    'authwerk_step_up' => [
        'path' => '/authwerk/step-up',
        'target' => BackendAccountController::class . '::stepUpAction',
    ],
    'authwerk_account_action' => [
        'path' => '/authwerk/account-action',
        'target' => BackendAccountController::class . '::accountActionAction',
    ],
    'authwerk_continue' => [
        'path' => '/authwerk/continue',
        'target' => BackendAccountController::class . '::continueAction',
    ],
];
