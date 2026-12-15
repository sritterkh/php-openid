<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Cache\Backend\FileBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

defined('TYPO3') or die();

// Provider metadata, JWK Sets and replay protection. Entries expire on their own; flushing is always safe.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['authwerk'] ??= [
    'frontend' => VariableFrontend::class,
    'backend' => FileBackend::class,
    'groups' => ['system'],
];

// Authenticates users whose OpenID Connect login was validated by an Authwerk endpoint in the same request. The high
// priority lets it answer before the password service; it ignores every request without such a validated login.
TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addService(
    'authwerk',
    'auth',
    Authwerk\Typo3\Authentication\AuthwerkAuthenticationService::class,
    [
        'title' => 'Authwerk OpenID Connect authentication',
        'description' => 'Logs in frontend and backend users authenticated by an OpenID Provider.',
        'subtype' => 'getUserFE,authUserFE,getUserBE,authUserBE',
        'available' => true,
        'priority' => 80,
        'quality' => 80,
        'os' => '',
        'exec' => '',
        'className' => Authwerk\Typo3\Authentication\AuthwerkAuthenticationService::class,
    ],
);
