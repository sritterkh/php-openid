<?php

declare(strict_types=1);

/*
 * Endpoints of the relying party that the suite calls directly (not through the browser): back-channel logout and
 * request objects passed by reference.
 * The runner writes the issuer of the current test module to var/current.json.
 */

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Sritterkh\Conformance\RelyingParties;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Jar\CacheRequestObjectPublisher;

require __DIR__ . '/../vendor/autoload.php';

$psr17 = new Psr17Factory();
$request = new ServerRequestCreator($psr17, $psr17, $psr17, $psr17)->fromGlobals();

// Request objects passed by reference (RFC 9101, section 5.2).
if ($request->getMethod() === 'GET' && preg_match('#^/request-objects/([A-Za-z0-9_-]+)$#', $request->getUri()->getPath(), $match) === 1) {
    $requestObject = RelyingParties::publisher()->find($match[1]);
    http_response_code($requestObject === null ? 404 : 200);
    header('Content-Type: ' . CacheRequestObjectPublisher::CONTENT_TYPE);
    echo $requestObject ?? '';

    return;
}

if ($request->getUri()->getPath() !== '/backchannel-logout' || $request->getMethod() !== 'POST') {
    http_response_code(404);

    return;
}

// OpenID Connect Back-Channel Logout 1.0, section 2.8: no caching, 200 on success, 400 on an invalid token.
header('Cache-Control: no-cache, no-store');
header('Pragma: no-cache');

/** @var array{issuer: string} $state */
$state = json_decode((string) file_get_contents(__DIR__ . '/../var/current.json'), true, flags: JSON_THROW_ON_ERROR);
try {
    $token = RelyingParties::create($state['issuer'])->backChannelLogout()->handle($request);
    error_log(sprintf('back-channel logout accepted: sub=%s sid=%s', $token->subject ?? '-', $token->sessionId ?? '-'));
    http_response_code(200);
} catch (OAuthException $e) {
    error_log('back-channel logout rejected: ' . $e->getMessage());
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'invalid_request', 'error_description' => $e->getMessage()]);
}
