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

## Implemented language steps

| PHP | Implementation |
| --- | --- |
| 5.4 | Verified baseline and changelog policy |
| 5.6 | Variadic argument helpers |
| 7.0 | Strict types and typed helper results |
| 7.1 | Nullable and void results; explicit constant visibility |
| 7.2 | Internal object connection parameter |
| 7.4 | Typed state properties and arrow reader |
| 8.0 | Union types and named attributes in variadic helpers |
| 8.1 | Native LoginMode enum; readonly options; first-class callable reader |
| 8.2 | Readonly options class; rejection of undeclared options |
| 8.3 | Typed protocol constants and override checking |
| 8.4 | Separate runtime verification; connection ownership is enforced from PHP 5.4 |
| 8.5 | NoDiscard warnings and array_first |
| 8.6 | Explicit endian formats for full-width protocol lengths |

The PHP 8.1 and 8.5 steps intentionally change the public API. Do not
backport those changes as compatibility shims to older branches. Newer branches
retain the earlier breaking changes and their migration notes.
