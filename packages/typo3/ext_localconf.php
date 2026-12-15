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
