# Changelog

Package versions describe the library API and runtime compatibility series.
PHP requirements are declared in composer.json; see docs/releases.md for the
maintenance branch mapping. Published tags are immutable.

## 14.0.0 — 2026-12-05

### Stable release

- First stable release of API series 14.x from the php8.6 maintenance line.
- Requires PHP >=8.6 <9.0. Install with composer require mitinsany/routeros-client.
- Includes the cumulative implementation and migration notes below.
- Breaking from historical 1.x: use setting/inspection methods instead of
  public properties and consume synchronization events through setEventHandler().
- Native LoginMode and SectionType enum cases are required; raw strings are rejected.
- Known protocol, asynchronous dispatch and ordering limitations remain
  documented in docs/architecture-review.md.

### PHPDoc review

#### Documentation

- Reviewed all source classes, declared methods and stored properties, including
  parameters, results, callback propagation and transport exceptions.
- Documented enum contracts, raw/completed responses, mutable legacy settings,
  and the distinction between synchronous failure results and thrown failures.
- Added tools/check-phpdoc.php to detect missing docs and parameter drift.
- No runtime behavior or public signatures changed.

### Callback synchronization events

#### Breaking changes

- setEventHandler($callback) receives immutable SynchronizationEvent DTOs.
  Passing null detaches the consumer; invalid handlers are rejected.
- getLogs()/getErrors() and the internal log/error arrays are removed.
  Applications own collection, formatting and persistence; see
  docs/synchronization-events.md for migration examples.
- SynchronizationEventType::ERROR reports validation, read and mutation errors.
  Mutation diagnostics carry operation/path/id and the unformatted RouterOS
  message. Configuration attributes are excluded from event payloads.
- Handler return values are ignored; handler exceptions propagate and stop
  subsequent work. Update results and continueOnError semantics are preserved.
- No consumer means no retained events; only a per-run failure flag is stored.

### Synchronization enumerations

#### Added

- SectionType, ConfigurationDirectiveType, SynchronizationOperation and
  SynchronizationEventType replace repeated synchronization string literals.
- Native backed enums are used; section() requires a SectionType case.

#### Breaking changes

- Replace section(..., 'addset', ...) with section(..., SectionType::ADD_SET, ...).
  Strings are rejected with TypeError, without a string compatibility overload.

- File directives and text log values remain unchanged.

### Property access

#### Fixed

- Synchronization preserves diagnostics from private client state through
  getErrorString(); regression coverage uses the real RouterOS command path.

#### Breaking changes

- Internal ReadOptions uses getProplist()/getQueryWords() instead of public fields.

- Client and synchronizer properties are private: use explicit getters/setters.
  See `docs/public-contract.md` for the complete migration table.
- Errors, logs and connection state are read-only through methods. Raw socket
  access and magic variable access are removed; use `setVariable()/getVariable()`.
- `setTimeout()` is available on Api, works before connection, validates a
  non-negative integer and also updates an active transport.
- Synchronizer connections expose error messages through `getErrorString()`;
  custom adapters must provide that method to include diagnostic text.

### Connection state ownership

#### Breaking changes

- `Api::$connected` is private on every PHP branch, starting with PHP 5.4.
  Replace `$client->connected` reads with `$client->isConnected()`.
  Remove direct writes: use `connect()` or `disconnect()` instead.
  The getter reports local authentication state, not a socket liveness probe.

### PHP 8.6

#### Changed

- Documented the complete verified PHP branch matrix and its PHPUnit profiles.
- Full-width word lengths use PHP 8.6's explicit big-endian `L>` formats in
  `pack()` and `unpack()` instead of assembling four bytes manually.
- Regression tests cover full-width lengths, including the high bit and
  `0xffffffff`, and verify the unchanged RouterOS wire bytes.
- The PHP 8.6 test image installs mbstring for PHPUnit. The library itself
  does not gain a new extension dependency.

#### Breaking changes

- Minimum PHP: 8.6. Earlier runtimes do not understand these endian format modifiers.
- Connection state is private from the PHP 5.4 baseline. The enum-only login
  modes from PHP 8.1 and required handling of operation results from PHP 8.5
  still apply.


### PHP 8.5

#### Changed

- `Api::connect()` and `Api::command()` use the native `#[NoDiscard]` attribute.
- Record normalization uses `array_first()` rather than changing an array's
  internal pointer with `reset()`.

#### Breaking changes

- Minimum PHP: 8.5.
- Ignoring the result of `connect()` or `command()` now emits `E_USER_WARNING`.
  Applications converting warnings to exceptions must update their call sites.

#### Migration

```php
// Before: the result was silently ignored.
$api->connect($host, $user, $password, LoginMode::PLAIN);

// Now: consume and handle the result.
if (!$api->connect($host, $user, $password, LoginMode::PLAIN)) {
    throw new RuntimeException($api->getErrorString());
}

// Explicitly discarding an unneeded result is supported by PHP 8.5.
(void) $api->command('/interface/print');
```

The enum requirement and private write access to connection status from earlier
steps continue to apply.


### PHP 8.4

#### Changed

- This line verifies the library on PHP 8.4. Connection state ownership is
  enforced from PHP 5.4, rather than introduced as an asymmetric public property.
- Native enum login modes from PHP 8.1 remain mandatory.

#### Breaking changes

- Minimum PHP: 8.4.

### PHP 8.3

#### Changed

- The full unsigned upper bound uses an `int|float` type, preserving the
  numeric literal's representation on platforms with narrower integers.
  Encoding still accepts only integer lengths, as before.
- Word-length boundaries are named, private typed integer constants, replacing
  repeated numeric limits without changing any RouterOS bytes.
- The test transport override uses `#[Override]` so PHP checks the inherited
  extension point. Added coverage for the maximum 32-bit word length.

#### Breaking changes

- The minimum PHP version is now 8.3. Authentication still requires native enums.


### PHP 8.2

#### Changed

- The test stream wrapper declares its PHP-managed context property explicitly,
  preventing dynamic-property deprecations on PHP 8.2 and newer.
- Read options are a native `readonly` class rather than individually readonly
  properties. Undeclared dynamic options are rejected with `Error`.
- Native enum authentication and the earlier language steps are retained.

#### Breaking changes

- The minimum PHP version is now 8.2. `ReadOptions` remains an internal helper,
  outside the public API contract.


### PHP 8.1

#### Changed

- `LoginMode` is a native string-backed enum; authentication dispatch uses
  an exhaustive `match` over its cases.
- Read options use an internal value object with promoted `readonly` properties.
- The transport reader uses first-class callable syntax.

#### Breaking changes

- Minimum PHP: 8.1.
- `LoginMode::AUTO`, `PLAIN` and `LEGACY` are enum objects, no longer strings.
- `Api::connect()` requires a `LoginMode` as its fourth argument and declares
  a `bool` return type. Strings, `null` and other types throw `TypeError`
  before transport use; no string conversion or compatibility path is provided.
- Subclasses overriding `connect()` must use a compatible signature.

#### Migration

```php
use MitinSany\RouterOS\Enum\LoginMode;

// Before: accepted on the older branches.
$api->connect($host, $user, $password, 'plain');

// Now: a native enum case is required.
$api->connect($host, $user, $password, LoginMode::PLAIN);
```

The three-argument call still defaults to `LoginMode::AUTO`. Use `$mode->value`
when a string is needed for storage or logging, not as the argument to `connect()`.
RouterOS authentication requests and challenge-response bytes are unchanged.


### PHP 8.0

#### Added

- Variadic argument helpers also accept native named attributes, for example
  `configureWithArguments('/queue/simple', name: 'client', comment: 'sync')`.

#### Changed

- Carries forward the PHP 5.6, 7.1, 7.2 and 7.4 language steps.
- Retains native union types for optional record indexes and protocol tags.
- PHPStan explicitly analyzes PHP 8.0 syntax.

#### Breaking changes

- Requires PHP 8.0 or newer. This line retains string-valued login modes;
  native enums will be introduced on the PHP 8.1 step.

### PHP 7.4

#### Changed

- Internal configuration and matching state use typed array and boolean properties.
- The transport word reader uses an arrow function with lexical `$this` binding.
- PHPStan explicitly targets PHP 7.4 rather than inferring PHP 7.2 from the
  separately installed development tools.

#### Breaking changes

- The minimum PHP version is now 7.4. PHP 7.3 can continue using the PHP 7.2
  implementation; no separate 7.3 implementation is needed for the current code.


### PHP 7.2

#### Changed

- The internal mutation-error handler declares a nullable `object` connection
  parameter and a boolean result.
- Development analysis uses PHPStan 1.12, which can run on PHP 7.2 and supports
  later PHP 7 syntax. It remains independent of the root Composer autoloader.

#### Breaking changes

- The minimum PHP version is now 7.2.


### PHP 7.1

#### Changed

- Uses nullable string returns for optional challenges and record identifiers.
- Uses `void` for internal logging and match bookkeeping.
- Login mode constants declare public visibility; they still contain strings.

#### Breaking changes

- The minimum PHP version is now 7.1. Use the PHP 7.0 baseline on older runtimes.


### PHP 7.0

#### Changed

- Carries forward the PHP 5.6 variadic argument helpers.
- Retains `strict_types` and native `array`, `bool` and `string` return types
  in internal sentence/comparison helpers.

#### Breaking changes

- Requires PHP >=7.0 <8.0. PHP 5.x users remain on the earlier branches.

### PHP 5.6

#### Changed

- README identifies this branch's PHP requirement; branch documentation
  distinguishes API breaking changes from protocol behavior changes.
- Argument helpers use native variadic parameters instead of `func_get_args()`.
  Argument order and pass/ignore behavior are preserved.

#### Breaking changes

- This branch requires PHP 5.6 or newer (below PHP 7). PHP 5.4/5.5 users must
  continue using the `php5` baseline.


### Baseline implementation

#### Added

- RouterOS AUTO, PLAIN and LEGACY authentication modes.
- Configuration reconciliation, per-section read options and ordered API queries.
- Optional continuation after mutation failures, with an `errors` collection.
- A PHP evolution policy: start at PHP 5.4 and introduce newer language features
  on successive branches where they improve this library.
- Regression coverage for the argument helpers, including reverse order and
  pass/ignore rules, before replacing `func_get_args()` on the PHP 5.6 step.

#### Changed

- Docker and CI can verify additional minor-version branches independently.
- Extracted sentence parsing, value comparison and desired-record indexing into
  internal helpers. These helpers are not part of the supported public API.
- Duplicate matching uses queues rather than rescanning consumed records.

#### Fixed

- Terminal `!fatal` replies preserve the RouterOS message without waiting for
  `!done` or overwriting it with an end-of-stream error.

#### Compatibility

- The `php5` baseline supports PHP 5.4 and retains string-valued `LoginMode`
  constants. Newer branches will record their own language and API changes above
  this shared history.
- This history is included in the stable release above; see docs/releases.md.
