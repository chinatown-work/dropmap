# Security policy

## Supported versions

Security fixes go into the latest release only.

| Version | Supported |
| --- | --- |
| 0.1.x | Yes |

## Reporting a vulnerability

Please report security issues privately. Do not open a public issue or pull request for them.

Email [support@chinatown.work](mailto:support@chinatown.work) with "Dropmap security" in the subject line, and include:

- The version or commit you tested
- The affected file or route
- Steps to reproduce the issue
- What an attacker could do with it

Please give us reasonable time to investigate and release a fix before you disclose the issue publicly. Test only against your own installation.

## Known limitations

Dropmap is an early release. The following are known and documented in the [README](README.md#before-you-expose-it):

- There is no built-in login. The admin and dashboard routes are open to anyone who can reach them.
- `/webhook.php` accepts unsigned requests when `STRIPE_WEBHOOK_SECRET` is not set.

You are responsible for securing your own deployment.
