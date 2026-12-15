<?php

declare(strict_types=1);

return [
    'oidcauth_test_links' => [
        'path' => '/oidcauth-test/links',
        'access' => 'public',
        'target' => Sritterkh\OidcAuth\Tests\Functional\Fixtures\Extensions\OidcauthTest\LinksController::class,
    ],
];
