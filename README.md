# MitinSany RouterOS client

An independently authored PHP client for the MikroTik RouterOS API protocol.

## Installation

```sh
composer require mitinsany/routeros-client
```

This release is **2.0.0**, API series **2.x**, for PHP
`>=5.4 <7.0`. To stay in this compatibility series:

```sh
composer require "mitinsany/routeros-client:^2.0"
```

Composer selects a suitable stable release for new projects using PHP and
project requirements. See [the release series table](docs/releases.md) for all
supported PHP lines and upgrade rules.

## Library

The `php5` maintenance branch supports PHP `>=5.4 <7.0`.
The library exposes the `MitinSany\RouterOS` namespace.

`Api::connect()` supports `LoginMode::AUTO` by default, plus explicit
`LoginMode::PLAIN` for RouterOS 6.43+ and `LoginMode::LEGACY` for challenge-
response authentication on older RouterOS releases.

The supported public surface is recorded in
[docs/public-contract.md](docs/public-contract.md). Protocol behavior and
command helpers are covered by isolated tests.

See [docs/branching.md](docs/branching.md) for Docker verification commands
and the PHP branch policy.

The clean-room technical provenance is described in
[docs/provenance.md](docs/provenance.md).

See [CHANGELOG.md](CHANGELOG.md) for changes and migration notes, and
[docs/php-evolution.md](docs/php-evolution.md) for the language evolution policy.

Synchronization reports events through an optional callback; callers control
formatting and storage. See [synchronization events](docs/synchronization-events.md)
for the DTO contract and migration from getLogs()/getErrors().

Run `php tools/check-phpdoc.php` to check source PHPDoc completeness and parameter
names against the loaded branch's declarations. Review types and exceptions
alongside the implementation; this check does not prove their semantics.
