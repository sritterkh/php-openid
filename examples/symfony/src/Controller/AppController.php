<?php

declare(strict_types=1);

namespace App\Controller;

use Sritterkh\OpenIdBundle\Security\OpenIdUser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Three pages without templates: the home page with the login link and errors, a page for signed-in users and one for
 * administrators.
 */
final class AppController
{
    #[Route('/', name: 'app_home')]
    public function home(AuthenticationUtils $authentication, #[CurrentUser] ?OpenIdUser $user): Response
    {
        $error = $authentication->getLastAuthenticationError();
        $body = $error !== null ? '<p class="error">' . self::e($error->getMessageKey()) . '</p>' : '';
        $body .= $user === null
            ? '<p><a class="button" href="/openid/keycloak/login?_target_path=/account">Sign in with Keycloak</a></p>'
            : '<p>Signed in as <strong>' . self::e($user->getUserIdentifier()) . '</strong>. <a href="/logout">Sign out</a></p>';

        return self::page('Home', $body . '<ul><li><a href="/account">Account</a> (signed-in users)</li><li><a href="/admin">Administration</a> (role ROLE_ADMIN)</li></ul>');
    }

    #[Route('/account', name: 'app_account')]
    public function account(#[CurrentUser] OpenIdUser $user): Response
    {
        $rows = '';
        foreach (['provider' => $user->provider, 'issuer' => $user->issuer, 'subject' => $user->subject, 'roles' => implode(', ', $user->getRoles())] + $user->claims as $name => $value) {
            $rows .= '<tr><th>' . self::e((string) $name) . '</th><td>' . self::e(\is_scalar($value) ? var_export($value, true) : (string) json_encode($value)) . '</td></tr>';
        }

        return self::page('Account', '<table>' . $rows . '</table><p><a href="/logout">Sign out</a> (also at Keycloak)</p>');
    }

    #[Route('/admin', name: 'app_admin')]
    public function admin(#[CurrentUser] OpenIdUser $user): Response
    {
        return self::page('Administration', '<p>' . self::e($user->getUserIdentifier()) . ' has the role ROLE_ADMIN, mapped from the realm role "symfony-admin" in the access token.</p>');
    }

    private static function page(string $title, string $body): Response
    {
        return new Response(<<<HTML
            <!doctype html>
            <html lang="en"><head><meta charset="utf-8"><title>{$title} · OpenID Connect for Symfony</title>
            <style>body{font:16px/1.5 system-ui,sans-serif;max-width:48rem;margin:2rem auto;padding:0 1rem}th{text-align:left;padding-right:1rem}
            .button{display:inline-block;padding:.5rem 1rem;background:#4d4d8f;color:#fff;border-radius:4px;text-decoration:none}.error{color:#b00020}</style>
            </head><body><p><a href="/">Home</a></p><h1>{$title}</h1>{$body}</body></html>
            HTML);
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
