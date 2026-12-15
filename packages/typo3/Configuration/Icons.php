<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

$icons = [
    'authwerk-extension' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:authwerk/Resources/Public/Icons/Extension.svg',
    ],
    'authwerk-module' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:authwerk/Resources/Public/Icons/Extension.svg',
    ],
    'authwerk-provider' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:authwerk/Resources/Public/Icons/provider.svg',
    ],
];
foreach (['bare_id', 'keycloak', 'entra_id', 'adfs', 'google', 'generic'] as $type) {
    $icons['authwerk-provider-' . $type] = [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:authwerk/Resources/Public/Icons/Providers/' . $type . '.svg',
    ];
}

return $icons;
