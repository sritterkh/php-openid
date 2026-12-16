<?php

declare(strict_types=1);

namespace Sritterkh\Conformance;

use Nyholm\Psr7\ServerRequest;
use RuntimeException;
use Sritterkh\OAuth\Grant\AuthorizationCode\ArrayTransactionStore;
use Sritterkh\OpenIdConnect\AuthenticationResult;
use Sritterkh\OpenIdConnect\Discovery\WebFinger;
use Sritterkh\OpenIdConnect\Logout\LogoutRequest;
use Sritterkh\OpenIdConnect\RelyingParty;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;

/**
 * What an application does in each test module. The suite decides from the requests it receives (or does not
 * receive) whether the relying party behaved correctly; the harness only plays application and browser.
 */
final class Scenarios
{
    public function __construct(
        private readonly Browser $browser,
    ) {}

    /**
     * Runs the scenario of a module and returns notes for the report. Exceptions of the library are the expected
     * outcome of negative tests and are passed on to the caller.
     *
     * @return list<string>
     */
    public function run(TestContext $test): array
    {
        $module = $test->module;
        $notes = [];
        $issuer = $test->issuer;
        if (str_contains($module, 'webfinger')) {
            // OpenID Connect Discovery 1.0, section 2: the user enters an identifier, WebFinger yields the issuer.
            $host = (string) parse_url($issuer, \PHP_URL_HOST) . ':' . (string) parse_url($issuer, \PHP_URL_PORT);
            $input = str_contains($module, 'acct')
                ? \sprintf('acct:%s.%s@%s', $test->alias, $module, $host)
                : \sprintf('https://%s/%s/%s', $host, $test->alias, $module);
            $issuer = new WebFinger(RelyingParties::environment())->discoverIssuer($input);
            $notes[] = \sprintf('WebFinger for "%s" yields the issuer %s', $input, $issuer);
        }

        if (str_contains($module, 'discovery-openid-config') || str_contains($module, 'discovery-webfinger')) {
            // The module ends once the configuration was read.
            return [...$notes, 'read the provider configuration: ' . $test->relyingParty(issuer: $issuer, register: false)->providerMetadata()->issuer()];
        }
        if (str_contains($module, 'dynamic-registration')) {
            $test->relyingParty();

            return ['registered the client "' . $test->registeredClient()?->clientId . '"'];
        }
        // The module ends with the JWKS request during ID token validation; a UserInfo request would come too late.
        $rp = $test->relyingParty(!str_contains($module, 'discovery-jwks-uri-keys'), $issuer);
        $request = new AuthenticationRequest();
        if (($test->variant['response_mode'] ?? null) === 'form_post') {
            $request = $request->withParameter('response_mode', 'form_post');
        }

        if ($test->fapi) {
            return [...$notes, ...$this->fapi($rp, $test, $request)];
        }

        return [...$notes, ...match (true) {
            str_contains($module, 'signing-key-rotation') && !str_contains($module, 'just-before') => $this->loginTwice($rp, $request),
            str_contains($module, 'refresh-token') => $this->refresh($rp, $request),
            str_contains($module, '3rd-party-init-login') => $this->thirdPartyInitiatedLogin($rp, $test->browserUrls()),
            str_contains($module, 'frontchannel') => $this->frontChannelLogout($rp, $request),
            str_contains($module, 'rpinitlogout') || str_contains($module, 'rp-init-logout') => $this->rpInitiatedLogout($rp, $request),
            default => $this->login($rp, $request)[1],
        }];
    }

    /**
     * Authentication request, callback, token request, ID token validation, UserInfo request.
     *
     * @return array{AuthenticationResult, list<string>}
     */
    public function login(RelyingParty $rp, AuthenticationRequest $request): array
    {
        $session = [];
        $redirect = $rp->authorize($request);
        new ArrayTransactionStore($session)->save($redirect->transaction);
        $callback = $this->browser->navigate($redirect->url);
        $result = $rp->handleCallback($callback, new ArrayTransactionStore($session));

        return [$result, [\sprintf('logged in as "%s"%s', $result->subject(), $result->userInfo === null ? '' : ' with UserInfo')]];
    }

    /**
     * FAPI 2.0: log in, refresh where the module asks for it, and call the protected resource with the DPoP-bound
     * access token.
     *
     * @return list<string>
     */
    private function fapi(RelyingParty $rp, TestContext $test, AuthenticationRequest $request): array
    {
        [$result, $notes] = $this->login($rp, $request);
        $tokens = $result->tokens;
        if (str_contains($test->module, 'refresh-token')) {
            $tokens = $rp->refresh($result)->tokens;
            $notes[] = 'refreshed the tokens';
        }
        $resource = rtrim($test->issuer, '/') . '/open-banking/v1.1/accounts';
        $response = $rp->oauth->resources()->send(RelyingParties::environment()->requestFactory->createRequest('GET', $resource), $tokens);
        if ($response->getStatusCode() !== 200) {
            throw new RuntimeException(\sprintf('The resource answered HTTP %d: %s', $response->getStatusCode(), substr((string) $response->getBody(), 0, 200)));
        }
        $notes[] = \sprintf('called the resource with %s token', $tokens->tokenType);

        return $notes;
    }

    /**
     * The suite sends the user to the initiate_login_uri of the client (OpenID Connect Core 1.0, section 4).
     *
     * @param list<string> $urls
     *
     * @return list<string>
     */
    private function thirdPartyInitiatedLogin(RelyingParty $rp, array $urls): array
    {
        $url = $urls[0] ?? throw new RuntimeException('The suite did not send the user to the initiate_login_uri');
        if (!$this->browser->isRelyingParty($url)) {
            throw new RuntimeException('The suite sent the user elsewhere: ' . $url);
        }
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $initiated = $rp->initiateLogin(new ServerRequest('GET', $url)->withQueryParams($query));
        [, $notes] = $this->login($rp, $initiated->authenticationRequest());

        return ['accepted the third-party initiated login', ...$notes];
    }

    /**
     * @return list<string>
     */
    private function loginTwice(RelyingParty $rp, AuthenticationRequest $request): array
    {
        [, $first] = $this->login($rp, $request);
        [, $second] = $this->login($rp, $request);

        return [...$first, ...$second];
    }

    /**
     * @return list<string>
     */
    private function refresh(RelyingParty $rp, AuthenticationRequest $request): array
    {
        [$result, $notes] = $this->login($rp, $request);
        $refreshed = $rp->refresh($result);
        $rp->userInfo($refreshed->tokens, $refreshed->idToken);
        $notes[] = 'refreshed the tokens and fetched UserInfo with the new access token';

        return $notes;
    }

    /**
     * RP-initiated logout; the suite sends a back-channel logout request to public/index.php meanwhile.
     *
     * @return list<string>
     */
    private function rpInitiatedLogout(RelyingParty $rp, AuthenticationRequest $request): array
    {
        [$result, $notes] = $this->login($rp, $request);
        $logout = $rp->logout()->start(new LogoutRequest(idTokenHint: $result->idToken->raw, postLogoutRedirectUri: RelyingParties::POST_LOGOUT_REDIRECT_URI));
        $return = $this->browser->navigate($logout->url);
        $rp->logout()->verifyReturn($return, (string) $logout->state);
        $notes[] = 'logged out at the provider and verified the return to the post-logout redirect URI';

        return $notes;
    }

    /**
     * The end-session endpoint renders a page that loads the front-channel logout URI of the relying party in an
     * iframe and then reports back to the suite. The harness performs both requests a browser would make.
     *
     * @return list<string>
     */
    private function frontChannelLogout(RelyingParty $rp, AuthenticationRequest $request): array
    {
        [$result, $notes] = $this->login($rp, $request);
        $logout = $rp->logout()->start(new LogoutRequest(idTokenHint: $result->idToken->raw, postLogoutRedirectUri: RelyingParties::POST_LOGOUT_REDIRECT_URI));
        $page = $this->browser->page($logout->url);

        // The page HTML-escapes the URL, and the suite puts unencoded special characters into "sid" on purpose;
        // the whole rest after "?" is the query.
        $iframe = html_entity_decode(self::scriptString($page, "iframe.src = '"), \ENT_QUOTES | \ENT_HTML5);
        parse_str(substr($iframe, (int) strpos($iframe, '?') + 1), $query);
        $parameters = $rp->frontChannelLogout()->handle(new ServerRequest('GET', RelyingParties::FRONTCHANNEL_LOGOUT_URI)->withQueryParams($query));
        $notes[] = 'front-channel logout request accepted: ' . json_encode($parameters, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);

        $callback = html_entity_decode(self::scriptString($page, "let url = '"), \ENT_QUOTES | \ENT_HTML5);
        $this->browser->page($callback . (str_contains($callback, '?') ? '&' : '?') . 'loaded=true');

        return $notes;
    }

    /**
     * Reads a JavaScript string literal (escaped with StringEscapeUtils.escapeEcmaScript) following a marker.
     */
    private static function scriptString(string $page, string $marker): string
    {
        $start = strpos($page, $marker);
        if ($start === false) {
            throw new RuntimeException('The page has no ' . trim($marker));
        }
        $start += \strlen($marker);
        $end = strpos($page, "'", $start);

        return stripcslashes(substr($page, $start, $end === false ? null : $end - $start));
    }
}
