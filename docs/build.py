"""Assembles the sources of the documentation site (GitHub Pages) in build/docs.

The hand-written pages come from docs/site. The reference of every package and the examples come from their README
files, which stay the single source: badges and the note about read-only split repositories are removed, GitHub alerts
become admonitions, and links are rewritten — to the page of another package where there is one, otherwise to the file
on GitHub.

Usage: python3 docs/build.py && mkdocs build --strict   (or: mkdocs serve)
"""

from __future__ import annotations

import re
import shutil
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SOURCE = ROOT / 'docs' / 'site'
TARGET = ROOT / 'build' / 'docs'
REPOSITORY = 'https://github.com/sritterkh/php-openid'

# library package directory -> (page, title)
PACKAGES = {
    'openid-connect': ('reference/openid-connect.md', 'OpenID Connect relying party'),
    'oauth-client': ('reference/oauth-client.md', 'OAuth 2.x client'),
    'jose': ('reference/jose.md', 'JOSE contracts'),
    'jose-web-token': ('reference/jose-web-token.md', 'JOSE backend (web-token)'),
    'oauth-test-kit': ('reference/oauth-test-kit.md', 'Test kit'),
    'integration-kit': ('reference/integration-kit.md', 'Integration kit'),
}

# integration package directory -> (page, title, local installation in examples/, how it uses the library)
INTEGRATIONS = {
    'typo3-oidcauthentication': ('examples/typo3.md', 'TYPO3 extension', 'typo3', [
        'Providers from database records and YAML in the array schema, one relying party per provider and context',
        'Guzzle of the core as HTTP client, the caching framework as PSR-16 cache',
        'Transactions in an encrypted cookie; PSR-15 middleware for the routes',
        'Frontend and backend users linked by issuer and subject, access conditions and group mapping on claim references',
        'Step-up with required `acr` for the backend, back-channel logout with a session registry',
        'The security assessment in the backend module',
    ]),
    'wordpress-oidcauthentication': ('examples/wordpress.md', 'WordPress plugin', 'wordpress', [
        'A PSR-18 adapter for `wp_remote_request()` and transients as PSR-16 cache',
        'Providers from the settings page or code; secrets encrypted with the keys of `wp-config.php`',
        'Transactions in an encrypted cookie; endpoints as `wp-login.php` actions',
        'Users linked by issuer and subject in user meta, roles and fields mapped from claim references',
        'RP-initiated, back- and front-channel logout; a release archive with scoped dependencies',
    ]),
    'symfony-bundle': ('examples/symfony.md', 'Symfony bundle', 'symfony', [
        'Symfony HttpClient and `cache.app` as PSR services, the bundle configuration in the array schema',
        'A security authenticator for the callback, usable as entry point of a firewall',
        'Users from your user provider, your own loader, or only from claims with role mapping',
        'Transactions in an encrypted cookie; RP-initiated logout from the logout event',
    ]),
    'contao-oidcauthentication': ('examples/contao.md', 'Contao bundle', 'contao', [
        'Built on the Symfony bundle: a Contao Manager plugin adds its authenticator to both Contao firewalls',
        'A set of routes per firewall (`_scope` frontend or backend) and Contao\'s user providers for loading accounts',
        'Members and backend users linked by issuer and subject, access conditions and group mapping on claim references',
        'A button on the backend login page and a content element for the website; RP-initiated logout',
    ]),
    'laravel-openid': ('examples/laravel.md', 'Laravel package', None, [
        'Guzzle and the cache store and log channel of the application as PSR services',
        'Routes with a controller; the callback accepts cross-site POSTs, bound by an encrypted transaction cookie',
        "Login with the session guard; Eloquent users linked by issuer and subject (`openid_identities`)",
        'An event for roles and permissions; RP-initiated logout',
    ]),
}

PAGES = {directory: entry[0] for directory, entry in (PACKAGES | INTEGRATIONS).items()}
EXAMPLE_PAGES = {'plain-php': 'examples/plain-php.md'} | {entry[2]: entry[0] for entry in INTEGRATIONS.values() if entry[2]}

ALERTS = {'NOTE': 'note', 'TIP': 'tip', 'IMPORTANT': 'info', 'WARNING': 'warning', 'CAUTION': 'danger'}


def main() -> None:
    if TARGET.exists():
        shutil.rmtree(TARGET)
    shutil.copytree(SOURCE, TARGET)

    for directory, (page, title) in PACKAGES.items():
        text = convert(read(f'packages/{directory}/README.md'), f'packages/{directory}', page)
        write(page, replace_title(text, title, f'`sritterkh/{directory}` · [source]({REPOSITORY}/tree/main/packages/{directory})'))

    for directory, (page, title, example, usage) in INTEGRATIONS.items():
        text = convert(read(f'packages/{directory}/README.md'), f'packages/{directory}', page)
        intro = (
            f'`sritterkh/{directory}` · [source]({REPOSITORY}/tree/main/packages/{directory})\n\n'
            '!!! example "How this example uses the library"\n'
            + ''.join(f'    - {item}\n' for item in usage)
            + '\n    See also [building a framework integration](../guides/framework-integration.md).\n'
        )
        text = replace_title(text, title, intro)
        if example is not None:
            local = convert(read(f'examples/{example}/README.md'), f'examples/{example}', page)
            text += f'\n## Try it locally\n\n[`examples/{example}`]({REPOSITORY}/tree/main/examples/{example})\n\n' + demote(drop_title(local))
        write(page, text)

    text = convert(read('examples/plain-php/README.md'), 'examples/plain-php', 'examples/plain-php.md')
    write('examples/plain-php.md', replace_title(text, 'Plain PHP', f'[`examples/plain-php`]({REPOSITORY}/tree/main/examples/plain-php)'))


def read(path: str) -> str:
    return (ROOT / path).read_text(encoding='utf-8')


def demote(text: str) -> str:
    return re.sub(r'^(#+) ', lambda match: '#' + match.group(1) + ' ', text, flags=re.M)


def convert(text: str, source_dir: str, page: str) -> str:
    text = re.sub(r'^\[!\[.*\n', '', text, flags=re.M)  # badge lines
    text = re.sub(r'^## License\n.*?(?=^## |\Z)', '', text, flags=re.M | re.S)  # the site footer names the license
    text = re.sub(r'^> \[!NOTE\]\n> This is a read-only split.*?(?=\n(?!>))', '', text, flags=re.M | re.S)
    text = convert_alerts(text)
    return rewrite_links(text, source_dir, page)


def convert_alerts(text: str) -> str:
    def admonition(match: re.Match[str]) -> str:
        kind = ALERTS[match.group(1)]
        lines = [re.sub(r'^> ?', '', line) for line in match.group(2).splitlines()]
        return f'!!! {kind}\n' + '\n'.join('    ' + line if line else '' for line in lines) + '\n'

    return re.sub(r'^> \[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\n((?:>.*\n?)+)', admonition, text, flags=re.M)


def rewrite_links(text: str, source_dir: str, page: str) -> str:
    depth = page.count('/')
    prefix = '../' * depth

    def target(url: str) -> str:
        split = re.fullmatch(r'https://github\.com/sritterkh/php-openid-([a-z0-9-]+)/?(#.*)?', url)
        if split and split.group(1) in PAGES:
            return prefix + PAGES[split.group(1)] + (split.group(2) or '')
        if re.match(r'^([a-z]+:|#|mailto:)', url):
            return url
        path, _, anchor = url.partition('#')
        resolved = (Path(source_dir) / path).as_posix()
        resolved = normalize(resolved)
        package = re.fullmatch(r'packages/([a-z0-9-]+)(?:/README\.md)?/?', resolved)
        if package and package.group(1) in PAGES:
            return prefix + PAGES[package.group(1)] + ('#' + anchor if anchor else '')
        example = re.fullmatch(r'examples/([a-z0-9-]+)(?:/README\.md)?/?', resolved)
        if example and example.group(1) in EXAMPLE_PAGES:
            return prefix + EXAMPLE_PAGES[example.group(1)]
        kind = 'blob' if '.' in Path(resolved).name else 'tree'
        return f'{REPOSITORY}/{kind}/main/{resolved}' + ('#' + anchor if anchor else '')

    return re.sub(r'(\]\()([^)\s]+)(\))', lambda m: m.group(1) + target(m.group(2)) + m.group(3), text)


def normalize(path: str) -> str:
    parts: list[str] = []
    for part in path.split('/'):
        if part in ('', '.'):
            continue
        if part == '..':
            if parts:
                parts.pop()
            continue
        parts.append(part)
    return '/'.join(parts)


def drop_title(text: str) -> str:
    return re.sub(r'\A# .*\n', '', text.lstrip(), count=1)


def replace_title(text: str, title: str, subtitle: str) -> str:
    return f'# {title}\n\n{subtitle}\n' + drop_title(text)


def write(page: str, text: str) -> None:
    path = TARGET / page
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(re.sub(r'\n{3,}', '\n\n', text).strip() + '\n', encoding='utf-8')


if __name__ == '__main__':
    main()
