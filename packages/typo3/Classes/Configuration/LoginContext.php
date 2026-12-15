<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Configuration;

/**
 * Where a provider can be used for login.
 */
enum LoginContext: string
{
    case Frontend = 'frontend';
    case Backend = 'backend';
}
