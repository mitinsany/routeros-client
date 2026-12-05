# PHP language evolution

Start at the PHP 5.4 implementation and move forward in PHP version order.
Create a new branch when a language feature materially improves this library.
A newer PHP runtime may use an earlier compatible implementation when there is
no useful code change for that runtime.

Existing branches `php5`, `php7` and `php8` remain the PHP 5.4, 7.0 and 8.0
baselines. Additional branches use names such as `php5.6`, `php7.4` and `php8.1`.
Do not delete or rewrite existing branches to introduce the new policy.

Common protocol corrections start at the oldest affected supported branch and
are carried forward in version order. Language-specific changes stay on their
branch and later branches. RouterOS wire bytes and command semantics must remain
equivalent unless a separate protocol change is explicitly documented.

Public API changes are allowed on newer branches. Do not introduce string/enum
bridges or other compatibility layers merely to preserve the older API.
For example, the PHP 8.1 step may require native `LoginMode` enum cases instead
of strings. Older branches continue to use the API their PHP runtime supports.

Every user-visible change must update `CHANGELOG.md` in the same commit:

- record new language requirements and behavior;
- identify breaking changes explicitly;
- show the old and new usage for a breaking API change;
- include changes to return types, exceptions, writable properties and warnings;
- carry prior entries forward without inventing release tags or release dates.

Before a language step is complete, test its minimum PHP runtime in Docker,
run PHPCS and the branch's available compatibility/static-analysis checks.
Update the CI matrix and installation documentation with the new branch.
Publish stable Composer tags only after the corresponding code and version
constraints have been verified.
