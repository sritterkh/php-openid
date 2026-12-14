<?php

declare(strict_types=1);

/*
 * Creates the relying party from environment variables. In a framework, this is the job of the DI container.
 *
 * OIDC_ISSUER          issuer identifier, e.g. http://localhost:8081/realms/authwerk
 * OIDC_CLIENT_ID       client ID
 * OIDC_CLIENT_SECRET   client secret (optional)
 * OIDC_CLIENT_KEY      path to a PEM/JWK private key for private_key_jwt (optional)
 * OIDC_REDIRECT_URI    redirect URI of this application, e.g. http://localhost:8080/callback
 */

use Authwerk\Jose\WebToken\WebTokenJoseProvider;
use Authwerk\OAuth\ClientAuth\AutomaticClientAuthentication;
use Authwerk\OAuth\Credential\KeyReference;
use Authwerk\OAuth\Credential\SecretReference;
use Authwerk\OAuth\Http\Environment;
use Authwerk\OpenIdConnect\Configuration\RelyingPartyConfiguration;
use Authwerk\OpenIdConnect\RelyingParty;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

require __DIR__ . '/vendor/autoload.php';

$env = static fn(string $name): ?string => is_string(getenv($name)) && getenv($name) !== '' ? (string) getenv($name) : null;

$psr17 = new Psr17Factory();
$environment = new Environment(
    httpClient: new Psr18Client(HttpClient::create(['timeout' => 10]), $psr17, $psr17),
    requestFactory: $psr17,
    streamFactory: $psr17,
    cache: new Psr16Cache(new FilesystemAdapter('authwerk', 3600, __DIR__ . '/var/cache')),
    jose: new WebTokenJoseProvider(),
);

$configuration = RelyingPartyConfiguration::builder('example')
    ->issuer($env('OIDC_ISSUER') ?? 'http://localhost:8081/realms/authwerk')
    ->clientId($env('OIDC_CLIENT_ID') ?? 'authwerk-example')
    ->clientAuthentication(new AutomaticClientAuthentication(
        secret: $env('OIDC_CLIENT_SECRET') === null ? null : SecretReference::environment('OIDC_CLIENT_SECRET'),
        key: $env('OIDC_CLIENT_KEY') === null ? null : KeyReference::file((string) $env('OIDC_CLIENT_KEY')),
    ))
    ->redirectUri($env('OIDC_REDIRECT_URI') ?? 'http://localhost:8080/callback')
    ->scopes('profile', 'email')
    ->build();

return RelyingParty::create($configuration, $environment);
