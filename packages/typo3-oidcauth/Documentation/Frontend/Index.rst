..  _frontend:

==============
Frontend login
==============

..  _frontend-site-set:

Enable the login on a site
==========================

Add the site set :guilabel:`OIDC Auth: OpenID Connect frontend login` to the
site. The login is opt-in per site; the setting
:confval:`oidcauth.frontend.providers <site-providers>` limits it to some
providers.

..  _frontend-endpoints:

Endpoints
=========

The endpoints live below the base of the site's default language. Their path
segment is `_oidcauth` by default and :confval:`configurable
<oidcauth-frontendpathsegment>`.

..  list-table::
    :header-rows: 1

    *   -   Endpoint
        -   Purpose
    *   -   :samp:`_oidcauth/{provider}/login?return_url=/account`
        -   Starts the login. `register=1` asks the provider for sign-up
            (`prompt=create`).
    *   -   :samp:`_oidcauth/{provider}/callback`
        -   The redirect URI to register at the provider; one per site, used
            for all flows.
    *   -   :samp:`_oidcauth/{provider}/initiate`
        -   Login initiated by the provider (`initiate_login_uri`).
    *   -   :samp:`_oidcauth/{provider}/stepup`
        -   :ref:`Step-up <developer-step-up>` for the signed-in user.
    *   -   :samp:`_oidcauth/{provider}/action`
        -   :ref:`Account action <developer-account-actions>` for the signed-in
            user.
    *   -   :samp:`_oidcauth/{provider}/logout?return_url=/`
        -   :ref:`Logout <frontend-logout>` here and at the provider.
    *   -   :samp:`_oidcauth/{provider}/logged-out`
        -   The post-logout redirect URI to register.
    *   -   :samp:`_oidcauth/{provider}/backchannel-logout`
        -   The back-channel logout URI to register.
    *   -   :samp:`_oidcauth/{provider}/frontchannel-logout`
        -   The front-channel logout URI to register.

Return URLs must point to the same host; other values are replaced by the site
base, so the login cannot be abused as an open redirect.

..  _frontend-logout:

Logout
======

The logout link of the content element ends the TYPO3 session and then the
session at the provider (RP-initiated logout); the user returns to the return
URL. Sessions created without OpenID Connect use TYPO3's regular logout.

When the user logs out at the provider or in another application, providers
supporting back-channel or front-channel logout notify TYPO3. The matching
sessions — frontend and backend — end with their next request. They are found
by the provider's session ID or the user's subject; the table
`tx_oidcauth_session` stores hashes of these values only.

..  _frontend-content-element:

Content element
===============

The content element :guilabel:`Login with OpenID Connect` shows a button per
provider. Signed-in users see the account actions of their provider (if
supported) and a logout link. Override the template with the site setting
:confval:`oidcauth.frontend.templateRootPath <site-templaterootpath>`.

..  _frontend-view-helpers:

View helpers
============

The namespace `oidcauth` is registered globally.

..  code-block:: html
    :caption: Custom login buttons

    <oidcauth:loginProviders as="providers" returnUrl="/account">
        <f:for each="{providers}" as="provider">
            <a href="{provider.url}" class="btn btn-{provider.type}">{provider.label}</a>
        </f:for>
    </oidcauth:loginProviders>

Each provider has `identifier`, `label`, `title`, `type`, `url` and
`registerUrl`. See :ref:`developer` for the step-up and account action view
helpers.

..  _frontend-errors:

Error codes
===========

After a failed login, the user returns to the return URL with
`oidcauth_error`:

`user_not_linked`
    The account is not linked to a TYPO3 user, and the provider does not
    create users.

`user_disabled`
    The TYPO3 user is disabled or not active.

`provisioning_not_allowed`
    No storage folder for new frontend users is configured.

`protocol.access_denied`
    The user cancelled or the provider denied the login.

`transaction.not_found`, `transaction.expired`
    The login was started in another browser or took too long.

`security.*`
    The response failed validation; details are logged.
