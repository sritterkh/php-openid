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

# package directory -> (page, title)
PACKAGES = {
    'openid-connect': ('library/openid-connect.md', 'OpenID Connect relying party'),
    'oauth-client': ('library/oauth-client.md', 'OAuth 2.x client'),
    'jose': ('library/jose.md', 'JOSE contracts'),
    'jose-web-token': ('library/jose-web-token.md', 'JOSE backend (web-token)'),
    'oauth-test-kit': ('library/oauth-test-kit.md', 'Test kit'),
    'integration-kit': ('library/integration-kit.md', 'Integration kit'),
    'typo3-oidcauthentication': ('integrations/typo3.md', 'TYPO3'),
    'wordpress-oidcauthentication': ('integrations/wordpress.md', 'WordPress'),
    'symfony-bundle': ('integrations/symfony.md', 'Symfony'),
    'laravel-openid': ('integrations/laravel.md', 'Laravel'),
}

# example directory -> (anchor, title)
EXAMPLES = {
    'plain-php': ('plain-php', 'Plain PHP'),
    'typo3': ('typo3', 'TYPO3'),
    'wordpress': ('wordpress', 'WordPress'),
    'symfony': ('symfony', 'Symfony'),
}

ALERTS = {'NOTE': 'note', 'TIP': 'tip', 'IMPORTANT': 'info', 'WARNING': 'warning', 'CAUTION': 'danger'}


def main() -> None:
    if TARGET.exists():
        shutil.rmtree(TARGET)
    shutil.copytree(SOURCE, TARGET)

    for directory, (page, title) in PACKAGES.items():
        readme = ROOT / 'packages' / directory / 'README.md'
        text = convert(readme.read_text(encoding='utf-8'), f'packages/{directory}', page)
        text = replace_title(text, title, f'`sritterkh/{composer_name(directory)}` · [source]({REPOSITORY}/tree/main/packages/{directory})')
        write(page, text)

    sections = []
    for directory, (anchor, title) in EXAMPLES.items():
        readme = ROOT / 'examples' / directory / 'README.md'
        text = convert(readme.read_text(encoding='utf-8'), f'examples/{directory}', 'examples.md')
        body = drop_title(text)
        body = re.sub(r'^(#+) ', lambda m: '#' + m.group(1) + ' ', body, flags=re.M)  # one level deeper
        sections.append(f'## {title} {{#{anchor}}}\n\n[Source]({REPOSITORY}/tree/main/examples/{directory})\n\n{body.strip()}\n')
    examples = (TARGET / 'examples.md').read_text(encoding='utf-8').replace('{examples}', '\n'.join(sections))
    write('examples.md', examples)


def composer_name(directory: str) -> str:
    return directory


def convert(text: str, source_dir: str, page: str) -> str:
    text = re.sub(r'^\[!\[.*\n', '', text, flags=re.M)  # badge lines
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
        if split and split.group(1) in PACKAGES:
            return prefix + PACKAGES[split.group(1)][0] + (split.group(2) or '')
        if re.match(r'^([a-z]+:|#|mailto:)', url):
            return url
        path, _, anchor = url.partition('#')
        resolved = (Path(source_dir) / path).as_posix()
        resolved = normalize(resolved)
        package = re.fullmatch(r'packages/([a-z0-9-]+)(?:/README\.md)?/?', resolved)
        if package and package.group(1) in PACKAGES:
            return prefix + PACKAGES[package.group(1)][0] + ('#' + anchor if anchor else '')
        example = re.fullmatch(r'examples/([a-z0-9-]+)(?:/README\.md)?/?', resolved)
        if example and example.group(1) in EXAMPLES:
            return prefix + 'examples.md#' + EXAMPLES[example.group(1)][0]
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
