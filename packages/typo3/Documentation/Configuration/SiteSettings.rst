..  _configuration-site:

=============
Site settings
=============

The site set :guilabel:`Authwerk: OpenID Connect frontend login`
(`authwerk/frontend`) enables the frontend login on a site and provides these
settings:

..  confval:: authwerk.frontend.enabled
    :name: site-enabled
    :type: boolean
    :default: true

    Offer the frontend endpoints on this site.

..  confval:: authwerk.frontend.providers
    :name: site-providers
    :type: list of strings
    :default: [] (all frontend providers)

    Identifiers of the providers available on this site.

..  confval:: authwerk.frontend.pathSegment
    :name: site-pathsegment
    :type: string
    :default: '' (the extension setting)

    Path segment of the endpoints on this site, e.g. `login` for
    :samp:`https://www.example.com/login/{provider}/callback`.

..  confval:: authwerk.frontend.templateRootPath
    :name: site-templaterootpath
    :type: string

    Additional template path with a :file:`Login.html` overriding the template
    of the login content element.
