<?php

declare(strict_types=1);

namespace Authwerk\TestKit\Tests;

use Authwerk\Jose\Algorithm\SignatureAlgorithm;
use Authwerk\Jose\WebToken\WebTokenJwsVerifier;
use Authwerk\Jose\WebToken\WebTokenKeyGenerator;
use Authwerk\TestKit\Cache\ArrayCache;
use Authwerk\TestKit\Clock\FrozenClock;
use Authwerk\TestKit\Http\MockHttpClient;
use Authwerk\TestKit\Http\RoutingHttpClient;
use Authwerk\TestKit\TestEnvironment;
use Authwerk\TestKit\Token\TokenFactory;
use DateTimeImmutable;
use LogicException;
use Nyholm\Psr7\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoutingHttpClient::class)]
#[CoversClass(MockHttpClient::class)]
#[CoversClass(ArrayCache::class)]
#[CoversClass(FrozenClock::class)]
#[CoversClass(TestEnvironment::class)]
#[CoversClass(TokenFactory::class)]
final class TestDoublesTest extends TestCase
{
    #[Test]
    public function theRoutingClientAnswersByMethodAndUrl(): void
    {
        $client = new RoutingHttpClient()
            ->respond('GET', 'https://op.example/jwks', 200, ['keys' => []])
            ->respond('POST', 'https://op.example/token', 400, 'plain');

        self::assertSame('{"keys":[]}', (string) $client->sendRequest(new Request('GET', 'https://op.example/jwks?x=1'))->getBody());
        self::assertSame(400, $client->sendRequest(new Request('POST', 'https://op.example/token'))->getStatusCode());
        self::assertCount(1, $client->requestsTo('https://op.example/jwks'));

        $this->expectException(LogicException::class);
        $client->sendRequest(new Request('GET', 'https://op.example/unknown'));
    }

    #[Test]
    public function theMockClientReplaysQueuedResponses(): void
    {
        $client = new MockHttpClient()->queueResponse(200, ['a' => 1])->queueHandler(static fn() => RoutingHttpClient::response(204));

        self::assertSame(200, $client->sendRequest(new Request('POST', 'https://x.example', [], 'a=b'))->getStatusCode());
        self::assertSame(['a' => 'b'], $client->lastFormParameters());
        self::assertTrue($client->hasPendingResponses());
        self::assertSame(204, $client->sendRequest(new Request('GET', 'https://x.example'))->getStatusCode());
        self::assertSame('GET', $client->lastRequest()->getMethod());
    }

    #[Test]
    public function theEnvironmentUsesTheDoubles(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('@1000'));
        $test = new TestEnvironment(null, $clock);
        $test->environment->cache->set('k', 'v', 60);
        $clock->advance('+5 seconds');

        self::assertSame($test->http, $test->environment->httpClient);
        self::assertSame('v', $test->cache->get('k'));
        self::assertSame(60, $test->cache->ttls['k']);
        self::assertSame(1005, $test->environment->clock->now()->getTimestamp());
    }

    #[Test]
    public function theTokenFactoryIssuesVerifiableTokens(): void
    {
        $factory = new TokenFactory();
        $now = new DateTimeImmutable('@1000');
        $claims = TokenFactory::idTokenClaims('https://op.example', 'rp', $now, ['sub' => 'alice', 'auth_time' => null]);

        $token = $factory->sign($claims, SignatureAlgorithm::PS256);
        $verified = new WebTokenJwsVerifier()->verify($token, $factory->publicKeys(), [SignatureAlgorithm::PS256]);

        self::assertSame(['sub' => 'alice', 'iss' => 'https://op.example', 'aud' => 'rp', 'exp' => 1300, 'iat' => 1000], $verified->claims());
        self::assertSame('PS256-key', $verified->key->keyId());
        self::assertCount(3, $factory->publicKeys());
        self::assertSame(43, \strlen(TokenFactory::accessTokenHash('at', SignatureAlgorithm::ES512)));
        self::assertCount(3, (explode('.', $factory->signWithSecret($claims, str_repeat('s', 32)))));

        $encryptionKey = new WebTokenKeyGenerator()->generateEncryptionKey(\Authwerk\Jose\Algorithm\KeyEncryptionAlgorithm::RsaOaep256, \Authwerk\Jose\Algorithm\ContentEncryptionAlgorithm::A256Gcm);
        self::assertCount(5, (explode('.', $factory->encrypt($token, $encryptionKey->toPublic()))));
    }
}
