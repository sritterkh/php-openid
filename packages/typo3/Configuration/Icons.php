<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

return [
    'authwerk-extension' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:authwerk/Resources/Public/Icons/Extension.svg',
    ],
    'authwerk-provider' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:authwerk/Resources/Public/Icons/provider.svg',
    ],
];
