<?php

declare(strict_types=1);

/**
 * Metadata for the TYPO3 Extension Repository (TER) and classic mode installations.
 * Composer installations use composer.json.
 */
$EM_CONF[$_EXTKEY] = [
    'title' => 'Authwerk – OpenID Connect login',
    'description' => 'OpenID Connect login for TYPO3 frontend and backend users: secure by default, PAR, security profiles, provider records and configuration as code.',
    'category' => 'services',
    'state' => 'beta',
    'author' => 'Authwerk contributors',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'php' => '8.4.0-8.99.99',
            'typo3' => '13.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
