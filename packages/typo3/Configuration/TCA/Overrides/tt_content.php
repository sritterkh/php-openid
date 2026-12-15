<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', [
    'label' => 'LLL:EXT:authwerk/Resources/Private/Language/locallang_db.xlf:tt_content.CType.authwerk_login',
    'description' => 'LLL:EXT:authwerk/Resources/Private/Language/locallang_db.xlf:tt_content.CType.authwerk_login.description',
    'value' => 'authwerk_login',
    'icon' => 'authwerk-provider',
    'group' => 'forms',
]);
$GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes']['authwerk_login'] = 'authwerk-provider';
$GLOBALS['TCA']['tt_content']['types']['authwerk_login'] = [
    'showitem' => '
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
            --palette--;;general,
            header,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
            --palette--;;hidden,
            --palette--;;access,
    ',
];
