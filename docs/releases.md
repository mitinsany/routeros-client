# Stable release series

Package versions follow semantic versioning. PHP requirements live in
composer.json; branch names do not determine a package version.

| Maintenance branch | PHP constraint | API series | First stable tag |
| --- | --- | --- | --- |
| `php5` | `>=5.4 <7.0` | `2.x` | `v2.0.0` |
| `php5.6` | `>=5.6 <7.0` | `3.x` | `v3.0.0` |
| `php7` | `>=7.0 <8.0` | `4.x` | `v4.0.0` |
| `php7.1` | `>=7.1 <8.0` | `5.x` | `v5.0.0` |
| `php7.2` | `>=7.2 <8.0` | `6.x` | `v6.0.0` |
| `php7.4` | `>=7.4 <8.0` | `7.x` | `v7.0.0` |
| `php8` | `>=8.0 <9.0` | `8.x` | `v8.0.0` |
| `php8.1` | `>=8.1 <9.0` | `9.x` | `v9.0.0` |
| `php8.2` | `>=8.2 <9.0` | `10.x` | `v10.0.0` |
| `php8.3` | `>=8.3 <9.0` | `11.x` | `v11.0.0` |
| `php8.4` | `>=8.4 <9.0` | `12.x` | `v12.0.0` |
| `php8.5` | `>=8.5 <9.0` | `13.x` | `v13.0.0` |
| `php8.6` | `>=8.6 <9.0` | `14.x` | `v14.0.0` |

The first releases in this table are dated 2026-12-05. Historical 1.0.0/1.0.1
versions are not reused: the new architecture changes the public contract.
A package major is an independently maintained compatibility series, not a
numeric encoding of PHP. Its minimum PHP version must not rise in a compatible
minor or patch update.

## Installing

For a new project, let Composer select a stable release compatible with its
PHP platform and other dependency constraints:

```sh
composer require mitinsany/routeros-client
```

With the initial releases above, PHP 7.2 selects 6.0.0, PHP 8.5 selects 13.0.0,
and PHP 8.6 selects 14.0.0 when no other requirement prevents that selection.
PHP 5.5 uses the PHP 5.4 line, and PHP 7.3 uses the PHP 7.2 line.

To stay within an existing API series, use an explicit constraint:

```sh
composer require "mitinsany/routeros-client:^6.0"
```

That requirement permits compatible 6.x updates; it does not migrate to a
different major automatically after a PHP upgrade. An existing composer.lock
pins exact releases; use composer update to resolve permitted updates.
config.platform.php, when set by a consumer, controls resolution instead of the
PHP version running Composer. Verify deployment requirements against the real
runtime. Libraries do not choose the consumer's config.platform setting.

## Subsequent versions

- Patch: compatible fixes, for example 14.0.0 to 14.0.1.
- Minor: compatible additions, for example 14.0.1 to 14.1.0.
- Major: incompatible API changes or a raised minimum PHP requirement.
- Allocate a new major from the next unused number; do not derive it from PHP.
  If a breaking API update uses 15.x for PHP 8.6, a subsequent PHP 8.7 line can
  receive 16.x. There is no collision.
- When a common breaking change affects multiple runtime lines, allocate their
  new series in increasing PHP order and update this table. Compatible fixes
  retain each existing series and are carried forward from the oldest affected
  line.
- Review major migrations in CHANGELOG.md; for example PHP 8.1 lines require
  native enum cases, while older lines use string constants.
- Stable tags are immutable. Never move, delete or reuse an already published
  version to change its contents.

## Release procedure

1. Make protocol fixes on the oldest affected branch and carry them forward.
2. Update the branch changelog, release series mapping and installation docs.
3. Verify PHP requirements, PHPDoc, release contents, minimum-runtime tests and
   the branch's style/compatibility/static-analysis checks.
4. Push branch commits and confirm CI succeeded on the exact candidate hashes.
5. Create annotated version tags on those verified commits and push them.
6. Compare Packagist source references with the tag targets, then verify a fresh
   Composer installation without a VCS override.

Do not add a version field to composer.json: Composer infers releases from Git
tags. Development branches remain available explicitly as dev-php* versions.
The stable releases include the documented implementation limitations in
architecture-review.md; publishing a tag does not imply those defects are fixed.
