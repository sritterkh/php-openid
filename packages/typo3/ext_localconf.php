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

// Backend login provider. With password login disabled for everyone, the password form is removed as well (the
// authentication service refuses password logins in any case).
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['backend']['loginProviders'][Authwerk\Typo3\LoginProvider\OpenIdConnectLoginProvider::IDENTIFIER] = [
    'provider' => Authwerk\Typo3\LoginProvider\OpenIdConnectLoginProvider::class,
    'sorting' => 75,
    'iconIdentifier' => 'authwerk-provider',
    'label' => 'LLL:EXT:authwerk/Resources/Private/Language/locallang.xlf:login.provider',
];
if (($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['authwerk']['backendPasswordLogin'] ?? null) === 'disabled') {
    unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['backend']['loginProviders'][1433416747]);
}

// <authwerk:loginProviders>, <authwerk:stepUp.url>, <authwerk:account.actionUrl>, … without namespace declaration.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces']['authwerk'] ??= ['Authwerk\\Typo3\\ViewHelpers'];

// Encrypts secrets and inline keys of provider records on save.
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['authwerk'] = Authwerk\Typo3\Hooks\EncryptSecretsOnSave::class;
