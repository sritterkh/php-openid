<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Cache\Backend\FileBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

defined('TYPO3') or die();

// Provider metadata, JWK Sets and replay protection. Entries expire on their own; flushing is always safe.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['oidcauth'] ??= [
    'frontend' => VariableFrontend::class,
    'backend' => FileBackend::class,
    'groups' => ['system'],
];

// Authenticates users whose OpenID Connect login was validated by an OIDC Auth endpoint in the same request. The high
// priority lets it answer before the password service; it ignores every request without such a validated login.
TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addService(
    'oidcauth',
    'auth',
    Sritterkh\OidcAuth\Authentication\OidcAuthAuthenticationService::class,
    [
        'title' => 'OIDC Auth OpenID Connect authentication',
        'description' => 'Logs in frontend and backend users authenticated by an OpenID Provider.',
        'subtype' => 'getUserFE,authUserFE,getUserBE,authUserBE',
        'available' => true,
        'priority' => 80,
        'quality' => 80,
        'os' => '',
        'exec' => '',
        'className' => Sritterkh\OidcAuth\Authentication\OidcAuthAuthenticationService::class,
    ],
);

// Backend login provider. With password login disabled for everyone, the password form is removed as well (the
// authentication service refuses password logins in any case).
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['backend']['loginProviders'][Sritterkh\OidcAuth\LoginProvider\OpenIdConnectLoginProvider::IDENTIFIER] = [
    'provider' => Sritterkh\OidcAuth\LoginProvider\OpenIdConnectLoginProvider::class,
    'sorting' => 75,
    'iconIdentifier' => 'oidcauth-provider',
    'label' => 'LLL:EXT:oidcauth/Resources/Private/Language/locallang.xlf:login.provider',
];
if (($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['oidcauth']['backendPasswordLogin'] ?? null) === 'disabled') {
    unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['backend']['loginProviders'][1433416747]);
}

// <oidcauth:loginProviders>, <oidcauth:stepUp.url>, <oidcauth:account.actionUrl>, … without namespace declaration.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces']['oidcauth'] ??= ['Sritterkh\\OidcAuth\\ViewHelpers'];

// Encrypts secrets and inline keys of provider records on save.
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['oidcauth'] = Sritterkh\OidcAuth\Hooks\EncryptSecretsOnSave::class;
