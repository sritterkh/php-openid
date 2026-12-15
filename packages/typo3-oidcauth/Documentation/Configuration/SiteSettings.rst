..  _configuration-site:

=============
Site settings
=============

The site set :guilabel:`OIDC Auth: OpenID Connect frontend login`
(`oidcauth/frontend`) enables the frontend login on a site and provides these
settings:

..  confval:: oidcauth.frontend.enabled
    :name: site-enabled
    :type: boolean
    :default: true

    Offer the frontend endpoints on this site.

..  confval:: oidcauth.frontend.providers
    :name: site-providers
    :type: list of strings
    :default: [] (all frontend providers)

    Identifiers of the providers available on this site.

..  confval:: oidcauth.frontend.pathSegment
    :name: site-pathsegment
    :type: string
    :default: '' (the extension setting)

    Path segment of the endpoints on this site, e.g. `login` for
    :samp:`https://www.example.com/login/{provider}/callback`.

..  confval:: oidcauth.frontend.templateRootPath
    :name: site-templaterootpath
    :type: string

    Additional template path with a :file:`Login.html` overriding the template
    of the login content element.
