<?php

declare(strict_types=1);

namespace Sritterkh\Conformance;

use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Plays the user agent: follows the redirects of the provider until it would navigate to the relying party, and
 * hands that navigation to the relying party as a server request instead. The relying party is never contacted
 * over HTTP by the browser, so its URIs need not be reachable.
 */
final class Browser
{
    private const MAX_REDIRECTS = 10;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $relyingPartyOrigin,
    ) {}

    /**
     * Opens a URL at the provider and returns the request that arrives at the relying party.
     */
    public function navigate(string $url): ServerRequestInterface
    {
        for ($hop = 0; $hop < self::MAX_REDIRECTS; ++$hop) {
            if ($this->isRelyingParty($url)) {
                return self::get($url);
            }

            $response = $this->http->request('GET', $url, ['max_redirects' => 0]);
            $status = $response->getStatusCode();
            $headers = $response->getHeaders(false);
            if ($status >= 300 && $status < 400 && isset($headers['location'][0])) {
                $url = self::resolve($url, $headers['location'][0]);

                continue;
            }

            $html = $response->getContent(false);
            $form = self::autoSubmittedForm($html);
            if ($form !== null && $this->isRelyingParty($form['action'])) {
                return new ServerRequest('POST', $form['action'], ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query($form['fields']))
                    ->withParsedBody($form['fields']);
            }

            throw new RuntimeException(\sprintf('The provider answered %s with HTTP %d and no navigation to the relying party: %s', $url, $status, substr(strip_tags($html), 0, 300)));
        }

        throw new RuntimeException('Too many redirects');
    }

    /**
     * Loads a page at the provider and returns its HTML (e.g. the front-channel logout page).
     */
    public function page(string $url): string
    {
        return $this->http->request('GET', $url, ['max_redirects' => 0])->getContent(false);
    }

    public function isRelyingParty(string $url): bool
    {
        return str_starts_with($url, $this->relyingPartyOrigin . '/');
    }

    private static function get(string $url): ServerRequestInterface
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return new ServerRequest('GET', $url)->withQueryParams($query);
    }

    private static function resolve(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location) === 1) {
            return $location;
        }
        $origin = (string) parse_url($base, \PHP_URL_SCHEME) . '://' . (string) parse_url($base, \PHP_URL_HOST) . (parse_url($base, \PHP_URL_PORT) === null ? '' : ':' . parse_url($base, \PHP_URL_PORT));

        return $origin . (str_starts_with($location, '/') ? $location : '/' . $location);
    }

    /**
     * Reads a form that a page submits on load (response_mode=form_post).
     *
     * @return array{action: string, fields: array<string, string>}|null
     */
    private static function autoSubmittedForm(string $html): ?array
    {
        if (preg_match('#<form[^>]*action="([^"]+)"[^>]*>(.*?)</form>#is', $html, $form) !== 1) {
            return null;
        }
        $fields = [];
        preg_match_all('#<input[^>]*>#i', $form[2], $inputs);
        foreach ($inputs[0] as $input) {
            if (preg_match('#name="([^"]*)"#i', $input, $name) === 1 && preg_match('#value="([^"]*)"#i', $input, $value) === 1) {
                $fields[html_entity_decode($name[1])] = html_entity_decode($value[1]);
            }
        }

        return ['action' => html_entity_decode($form[1]), 'fields' => $fields];
    }
}
