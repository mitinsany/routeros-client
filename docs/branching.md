# Branch maintenance

Stable package versions and their PHP constraints are mapped in [releases.md](releases.md).

Start from PHP 5.4 and carry language changes forward in PHP version order.
Each branch's `CHANGELOG.md` contains the cumulative changes up to that step.
Newer branches may intentionally break the public API; read their migration
notes before changing a consumer's dependency constraint.

| Branch | Minimum PHP | Docker service | PHPUnit profile |
| --- | --- | --- | --- |
| `php5` | 5.4 | `php54` | `php54` |
| `php5.6` | 5.6 | `php56` | `php54` |
| `php7` | 7.0 | `php70`, additionally `php72` | `php70`, `php72` |
| `php7.1` | 7.1 | `php71` | `php70` |
| `php7.2` | 7.2 | `php72` | `php72` |
| `php7.4` | 7.4 | `php74` | `php72` |
| `php8` | 8.0 | `php80` | `php80` |
| `php8.1` | 8.1 | `php81` | `php80` |
| `php8.2` | 8.2 | `php82` | `php80` |
| `php8.3` | 8.3 | `php83` | `php80` |
| `php8.4` | 8.4 | `php84` | `php80` |
| `php8.5` | 8.5 | `php85` | `php80` |
| `php8.6` | 8.6 | `php86` | `php80` |

PHP 5.x lines require PHP below 7.0, PHP 7.x lines require PHP below 8.0,
and PHP 8.x lines require PHP below 9.0. The exact authoritative constraint
is in each branch's `composer.json`.

There is no separate PHP 5.5 or 7.3 implementation: the current code has no
useful language-specific change for those steps. Use the PHP 5.4 or 7.2
implementation respectively.

Check out the intended branch before running its checks. For example, on
`php8.1`:

```sh
docker compose run --rm composer --working-dir=/app/tools/phpunit/php80 install --no-interaction --prefer-dist
docker compose run --rm php81 php tools/test.php
docker compose run --rm composer --working-dir=/app/tools install --no-interaction --prefer-dist
docker compose run --rm php81 php tools/vendor/bin/phpcs --standard=phpcs.xml.dist
docker compose run --rm php81 php tools/vendor/bin/phpstan analyse src --configuration=phpstan.neon --no-progress
docker compose run --rm php81 php tools/audit-release.php
```

Select the service and PHPUnit profile from the table for other branches.
The profile identifies a compatible PHPUnit installation, not the PHP runtime:
for example, `php8.6` uses the `php80` PHPUnit profile but executes it on PHP 8.6.

For PHP 5.4 and 5.6, install the `php54` profile and run PHPCS plus
PHPCompatibility instead of PHPStan:

```sh
docker compose run --rm php54 php tools/vendor/bin/phpcs --runtime-set installed_paths tools/vendor/phpcompatibility/php-compatibility --standard=phpcompatibility.xml.dist
```

Use `php56` in that command on `php5.6`; its compatibility configuration
targets PHP 5.6. PHP 7.0/7.1 use PHPStan 0.9, PHP 7.2/7.4 use PHPStan 1.12,
and PHP 8.x use PHPStan 2. PHPStan targets the branch's language version rather
than the separate tools project's platform.

Minimum-runtime Docker checks are mandatory. A newer runtime is not a
substitute for checking the branch's minimum version. Composer runs in a
separate TLS-enabled container. The PHP 8.6 test image adds mbstring for PHPUnit;
this does not add an extension requirement to the library.

See `php-evolution.md` for the change policy. Do not publish a stable tag
until its code, PHP constraint, changelog and CI have been reviewed. Tags
identify package releases; Composer selects a compatible release using
`require.php`, not the branch name.
