# Security policy

These libraries handle authentication and cryptographic material, so we take security reports seriously.

## Supported versions

Nothing has been released yet. Once 1.0 is out, the latest minor release receives security fixes; the
previous minor release receives fixes for critical issues for six months after the next minor release.

## Reporting a vulnerability

**Please do not open public issues, discussions or pull requests for security problems.**

Report vulnerabilities privately via
[GitHub private vulnerability reporting](https://github.com/sritterkh/php-oauth-oidc/security/advisories/new). Please include:

- the affected package(s) and version or commit,
- a description of the issue and its impact,
- steps to reproduce or a proof of concept,
- the relevant specification section, if the issue is a deviation from a standard.

We aim to acknowledge reports within three working days and to provide an assessment within ten working days. We
coordinate disclosure with you, publish a GitHub security advisory with a CVE where applicable, and credit you unless
you prefer to remain anonymous.

## Scope

In scope are all packages of this repository. Out of scope are vulnerabilities in third-party dependencies (please
report them upstream; we will update promptly) and issues that require a misconfiguration explicitly enabled through
the legacy security profile.
