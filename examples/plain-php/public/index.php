<?php

declare(strict_types=1);

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Grant\AuthorizationCode\ArrayTransactionStore;
use Sritterkh\OAuth\Token\TokenSet;
use Sritterkh\OpenIdConnect\AuthenticationResult;
use Sritterkh\OpenIdConnect\IdToken\IdToken;
use Sritterkh\OpenIdConnect\RelyingParty;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;

/** @var RelyingParty $rp */
$rp = require __DIR__ . '/../bootstrap.php';

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
    'use_strict_mode' => true,
]);

$psr17 = new Psr17Factory();
$request = new ServerRequestCreator($psr17, $psr17, $psr17, $psr17)->fromGlobals();
$transactions = new ArrayTransactionStore($_SESSION);
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

$e = static fn(mixed $value): string => htmlspecialchars(is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES);
$redirect = static function (string $url): never {
    header('Location: ' . $url, true, 302);
    exit;
};
$page = static function (string $title, string $body): never {
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width">',
        '<title>', htmlspecialchars($title), ' – OAuth/OpenID Connect example</title>',
        '<style>body{font:16px/1.5 system-ui,sans-serif;max-width:46rem;margin:2rem auto;padding:0 1rem}pre{background:#f4f4f4;padding:1rem;overflow:auto}a.button{display:inline-block;padding:.5rem 1rem;border:1px solid #333;border-radius:.3rem;text-decoration:none;margin-right:.5rem}</style>',
        '<h1>', htmlspecialchars($title), '</h1>', $body;
    exit;
};

try {
    switch ($path) {
        case '/login':
        case '/register':
            $authentication = $path === '/register' ? new AuthenticationRequest()->forRegistration() : new AuthenticationRequest();
            $authorization = $rp->authorize($authentication);
            $transactions->save($authorization->transaction);
            $redirect($authorization->url);

        case '/callback':
            $result = $rp->handleCallback($request, $transactions);
            session_regenerate_id(true); // prevent session fixation
            $_SESSION['user'] = [
                'id_token' => $result->idToken->raw,
                'id_token_claims' => $result->idToken->claims,
                'claims' => $result->claims()->all(),
                'session' => $result->sessionBinding()->toArray(),
                'tokens' => $result->tokens->toArray(),
            ];
            $redirect('/');

        case '/refresh':
            $user = $_SESSION['user'] ?? $redirect('/');
            $previous = new AuthenticationResult(new IdToken($user['id_token'], $user['id_token_claims']), TokenSet::fromArray($user['tokens']));
            $refreshed = $rp->refresh($previous);
            $_SESSION['user']['id_token'] = $refreshed->idToken->raw;
            $_SESSION['user']['id_token_claims'] = $refreshed->idToken->claims;
            $_SESSION['user']['tokens'] = $refreshed->tokens->toArray();
            $redirect('/');

        case '/logout':
            // Local logout only; see the openid-connect README for RP-initiated, front- and back-channel logout.
            $_SESSION = [];
            session_destroy();
            $redirect('/');

        case '/security':
            $report = $rp->assessSecurity();
            $rows = '';
            foreach ($report->findings as $finding) {
                $rows .= '<li><strong>' . $e($finding->rating->value) . '</strong> – ' . $e($finding->message)
                    . ($finding->recommendation === null ? '' : '<br><em>' . $e($finding->recommendation) . '</em>') . '</li>';
            }
            $page('Security assessment', '<p>Grade <strong>' . $e($report->grade()) . '</strong>, score ' . $e($report->score) . '/100</p>'
                . '<h2>Negotiated</h2><pre>' . $e($rp->oauth->context->negotiated()->describe()) . '</pre><h2>Findings</h2><ul>' . $rows . '</ul><p><a href="/">Back</a></p>');

        default:
            $user = $_SESSION['user'] ?? null;
            if ($user === null) {
                $page('OAuth/OpenID Connect example', '<p>You are not signed in.</p><p><a class="button" href="/login">Sign in</a><a class="button" href="/register">Create account</a><a class="button" href="/security">Security assessment</a></p>');
            }
            $page('Hello ' . ($user['claims']['name'] ?? $user['claims']['sub'] ?? ''), '<p><a class="button" href="/refresh">Refresh tokens</a><a class="button" href="/logout">Sign out</a><a class="button" href="/security">Security assessment</a></p>'
                . '<h2>Claims</h2><pre>' . $e($user['claims']) . '</pre><h2>Session binding</h2><pre>' . $e($user['session']) . '</pre>'
                . '<h2>Tokens</h2><p>Access token expires at ' . $e(date(DATE_ATOM, (int) $user['tokens']['expires_at'])) . '.</p>');
    }
} catch (OAuthException $exception) {
    error_log(sprintf('[oauth] %s %s', $exception->getMessage(), json_encode($exception->context())));
    http_response_code($exception->isUserFacing() ? 400 : 500);
    $page('Sign-in failed', '<p>' . $e($exception->publicMessage()) . '</p><p><small>Error code: ' . $e($exception->errorCode()->value) . '</small></p><p><a href="/">Back</a></p>');
}
