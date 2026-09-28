# Releasing

Packagist reads versions from Git tags, so `composer.json` deliberately has no `version` field.

1. Run `composer validate --strict` and `composer check`.
2. Update `CHANGELOG.md`, commit, and push `main`.
3. Create and push a semantic version tag such as `v0.1.0`.
4. For the first release, submit `https://github.com/AdsCrawl/adscrawl-php` at <https://packagist.org/packages/submit>.
5. Connect the Packagist account to GitHub and enable repository synchronization. Future tags are then indexed automatically.

Packagist stable releases are immutable. Never move or replace a published tag; release a new version instead.
