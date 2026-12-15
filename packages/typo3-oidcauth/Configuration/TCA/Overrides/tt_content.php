<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', [
    'label' => 'LLL:EXT:oidcauth/Resources/Private/Language/locallang_db.xlf:tt_content.CType.oidcauth_login',
    'description' => 'LLL:EXT:oidcauth/Resources/Private/Language/locallang_db.xlf:tt_content.CType.oidcauth_login.description',
    'value' => 'oidcauth_login',
    'icon' => 'oidcauth-provider',
    'group' => 'forms',
]);
$tca = is_array($GLOBALS['TCA'] ?? null) ? $GLOBALS['TCA'] : [];
$GLOBALS['TCA'] = array_replace_recursive($tca, [
    'tt_content' => [
        'ctrl' => ['typeicon_classes' => ['oidcauth_login' => 'oidcauth-provider']],
        'types' => [
            'oidcauth_login' => [
                'showitem' => '
                    --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
                        --palette--;;general,
                        header,
                    --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                        --palette--;;hidden,
                        --palette--;;access,
                ',
            ],
        ],
    ],
]);
