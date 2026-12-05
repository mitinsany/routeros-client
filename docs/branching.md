# Branch maintenance

| Branch | PHP requirement | Runtime profile |
| --- | --- | --- |
| `php7.4` | `>=7.4 <8.0` | `php74` |
| `php7.2` | `>=7.2 <8.0` | `php72` |
| `php7.1` | `>=7.1 <8.0` | `php71` |
| `php5` | `>=5.4 <7.0` | `php54` |
| `php7` | `>=7.0 <8.0` | `php70`, `php72` |
| `php8` | `>=8.0` | `php80` |

Apply protocol fixes in `php5` first, then transfer the reviewed change to
`php7` and `php8`. Newer branches may use their supported language features
with breaking API changes recorded in `CHANGELOG.md`; RouterOS wire bytes
must remain equivalent.

Install the required test profile before testing:

```sh
docker compose run --rm composer --working-dir=/app/tools/phpunit/php54 install
docker compose run --rm php54 php tools/test.php
docker compose run --rm composer --working-dir=/app/tools install
docker compose run --rm php54 php tools/vendor/bin/phpcs --standard=phpcs.xml.dist
docker compose run --rm php54 php tools/vendor/bin/phpcs --runtime-set installed_paths tools/vendor/phpcompatibility/php-compatibility --standard=phpcompatibility.xml.dist
docker compose run --rm php70 php tools/vendor/bin/phpstan analyse src --configuration=phpstan.neon --no-progress
```

The PHP 5.4 Docker run is mandatory for `php5`. PHP 7.2, PHP 7.0, and PHP 8.0
are additional runtime profiles, not replacements for that minimum-version
check. Composer runs in its own current, TLS-enabled container; the target PHP
containers execute only the installed tests. This keeps dependency installation
independent of obsolete crypto libraries in PHP 5.4.
