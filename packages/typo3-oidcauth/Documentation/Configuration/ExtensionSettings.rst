..  _configuration-extension:

==================
Extension settings
==================

Set in :guilabel:`Admin Tools > Settings > Extension Configuration` or in
:file:`config/system/settings.php`.

..  confval:: providersFile
    :name: oidcauth-providersfile
    :type: string
    :default: config/system/oidcauth.yaml

    YAML file with providers as code, absolute or relative to the project root.

..  confval:: backendPasswordLogin
    :name: oidcauth-backendpasswordlogin
    :type: string
    :default: allowed

    `allowed`: editors may still use passwords. `groups`: members of backend
    groups marked :guilabel:`Require OpenID Connect login` (also through
    subgroups) cannot. `disabled`: password logins are refused for everyone
    and the password form is removed. See :ref:`backend-password-login`.

..  confval:: frontendPathSegment
    :name: oidcauth-frontendpathsegment
    :type: string
    :default: _oidcauth

    Path segment of the frontend endpoints. Can be overridden per site with
    :confval:`oidcauth.frontend.pathSegment <site-pathsegment>`. Changing it
    changes the redirect URIs to register at the providers.

..  confval:: showBareIdPromotion
    :name: oidcauth-showbareidpromotion
    :type: boolean
    :default: true

    Show the section about Bare.ID in the backend module.
