<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

$icons = [
    'oidcauth-extension' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauth/Resources/Public/Icons/Extension.svg',
    ],
    'oidcauth-module' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauth/Resources/Public/Icons/Extension.svg',
    ],
    'oidcauth-provider' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauth/Resources/Public/Icons/provider.svg',
    ],
];
foreach (['bare_id', 'keycloak', 'entra_id', 'adfs', 'google', 'generic'] as $type) {
    $icons['oidcauth-provider-' . $type] = [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauth/Resources/Public/Icons/Providers/' . $type . '.svg',
    ];
}

return $icons;
