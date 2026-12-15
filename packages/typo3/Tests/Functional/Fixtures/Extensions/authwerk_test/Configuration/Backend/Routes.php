<?php

declare(strict_types=1);

return [
    'authwerk_test_links' => [
        'path' => '/authwerk-test/links',
        'access' => 'public',
        'target' => Authwerk\Typo3\Tests\Functional\Fixtures\Extensions\AuthwerkTest\LinksController::class,
    ],
];
