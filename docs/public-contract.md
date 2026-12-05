# Public contract

The package namespace is `MitinSany\RouterOS`. This document defines the
public names retained while the implementation is built.

## Breaking: property access

Client and synchronizer properties are private. Use explicit methods on every
PHP branch, including PHP 5.4; there is no property compatibility bridge.

| Previous access | Replacement |
| --- | --- |
| `$api->debug = true` | `$api->setDebug(true)`, `$api->isDebug()` |
| `$api->port = 8729` | `$api->setPort(8729)`, `$api->getPort()` |
| `$api->timeout = 7` | `$api->setTimeout(7)`, `$api->getTimeout()` |
| `$api->attempts`, `$api->delay` | `getAttempts()/setAttempts()`, `getDelay()/setDelay()` |
| `$api->errorNo`, `$api->errorString` | `getErrorNo()`, `getErrorString()` |
| `$router->readOnly = true` | `setReadOnly(true)`, `isReadOnly()` |
| `$router->hostname` | `getHostname()/setHostname()` |
| `$sync->vars` | `getVariables()` |
| `$sync->router = 'edge'` | `setVariable('router', 'edge')` |
| `$sync->router`, `isset($sync->router)` | `getVariable('router')`, `hasVariable('router')` |
| `unset($sync->router)` | `unsetVariable('router')` |
| `$sync->logs`, `$sync->errors`, `getLogs()`, `getErrors()` | `setEventHandler($callback)` |
| `$sync->showIgnored` | `isShowIgnored()/setShowIgnored()` |
| `$sync->currentContext` | `getCurrentContext()/setCurrentContext()` |

Connection state and errors have no public setters. Socket access is removed;
use connection and command methods. Returned variable arrays are
snapshots, not references to mutable internal state. Events go to a callback;
the synchronizer does not retain logs or error lists. Existing `define()` and
`variable()` methods remain available. `setVariable($key, null)` removes the
variable. Magic variable reads/writes/unsets now throw `LogicException`;
`isset` on an inaccessible property returns false.

`setTimeout()` is now available on Api as well as RouterOS. It works before
connecting and returns true, and updates a current transport before committing
the new setting. It requires a non-negative integer and throws
`InvalidArgumentException` otherwise. Boolean settings cast their input to bool.
Other setting accessors preserve the previous values without adding validation.
Attempts/delay/hostname/showIgnored/currentContext remain stored settings; this
change does not give these previously unused settings new behavior.

## Synchronization enumerations

The Enum namespace contains SectionType (VALUE, SET, ADD_SET, ADD_SET_ORDER),
ConfigurationDirectiveType (DEFINE, CONFIG, IGNORE, PASS),
SynchronizationOperation (ADD, SET, REMOVE, MOVE), and SynchronizationEventType
(ADD, SET, REMOVE, MOVE, IGNORE, NO_PASS). The latter two describe mutations and
diagnostic events respectively, rather than unrestricted RouterOS command paths.

These are native backed enums. section() accepts only a SectionType case;
passing strings throws TypeError. File directive strings are converted by the
parser at its input boundary.

```php
use MitinSany\RouterOS\Enum\SectionType;

$sync->section('queues', '/queue/simple', SectionType::ADD_SET, 'name');
```

Enum values preserve the existing file grammar and event names, including
addset_order and nopass. SynchronizationEventType also includes ERROR for
validation, read and mutation failures. Event formatting belongs to callers.

## Api

No public properties. Settings use `isDebug()/setDebug()`,
`getPort()/setPort()`, `getTimeout()/setTimeout()`,
`getAttempts()/setAttempts()` and `getDelay()/setDelay()`.
Errors use read-only `getErrorNo()` and `getErrorString()` methods.

`connect()` and `command()` are marked `#[NoDiscard]`. Ignoring their results
emits `E_USER_WARNING`; consume the result or explicitly discard it with `(void)`.

Public methods: `connect()`, `isConnected()`, `debug()`, `write()`, `encodeLength()`, `read()`,
`parseResponse()`, `disconnect()`, `parseResponseForSmarty()`,
`changeArrayKeyName()`, and `command()`.

`connect($ip, $login, $password, LoginMode $loginMode = LoginMode::AUTO): bool`
accepts only native enum cases as the fourth argument. Raw strings and other
types throw `TypeError` before any transport operation. The accepted cases are
`LoginMode::AUTO`, `LoginMode::PLAIN`, and `LoginMode::LEGACY`; omitted mode
means `AUTO`. `PLAIN` sends one modern name/password request. `LEGACY` obtains
a RouterOS MD5 challenge and sends the corresponding response. `AUTO` first
sends the modern request, then uses the same connection for a legacy response
only when RouterOS returns a valid challenge. It returns `false` for a trap,
transport error, invalid challenge, or unsuccessful connection, setting
`errorString` when a message is available. `command($path, $attributes)` writes `=key=value` attributes and
returns an array of `!re` records; it returns `false` after `!trap`, `!fatal`,
or a transport failure. Attribute values preserve embedded equal signs.
`read()` stops after `!done` or terminal `!fatal`; a `!trap` is read through
the following `!done`. With its default argument it returns parsed records,
otherwise it returns raw response sentences. A terminal fatal reply does not
require a following `!done`; its message is preserved in `errorString` by
`connect()` and `command()`.

`connected` is private starting with the PHP 5.4 baseline. Use `isConnected()`
to inspect the local authentication flag; use `connect()` and `disconnect()` to
change it. The getter does not test remote socket liveness.

## RouterOS

No public properties. Use `getHostname()/setHostname()` and
`isReadOnly()/setReadOnly()` for settings. The socket is internal.

Public methods: `setTimeout()`, `getAll()`, `set()`, `reboot()`, `fetchUrl()`,
`cancel()`, `move()`, `add()`, `remove()`, `unsetValue()`, `scan()`,
`frequencyMonitor()`, `listen()`, `bandwidthTest()`, and `dispatch()`.

`getAll($path)` reads `!re` records from `$path/print` and returns `false` on
`!trap`. Its optional final `$queryWords` array is emitted unchanged after
attributes, preserving RouterOS query-word order. Mutating helpers return `true` after `!done`, `false` after a trap or
when `readOnly` is true, and a callback tag when passed a callback. `listen()`
always requires a callback and returns its tag. `dispatch(&$continue)` calls
callbacks as `($router, $success, $reply)`; an `!re` reply has `true` and an
attribute array, `!trap` has `false`, and `!done` has `true` and `null`.
Setting `$continue` to `false` stops further callback invocation.

## ConfigurationSynchronizer

No public properties. Variables use `getVariable()`, `setVariable()`,
`getVariables()`, `hasVariable()` and `unsetVariable()`; results use
`setEventHandler()` with a SynchronizationEvent DTO. Settings use `isShowIgnored()/setShowIgnored()`
and `getCurrentContext()/setCurrentContext()`.

Public methods: `variable()`, `configureWithArguments()`,
`configureReversedWithArguments()`, `ignoreWithArguments()`,
`passWithArguments()`, `parseFile()`, `replace()`, `error()`, `define()`,
`config()`, `cmd()`, `ignore()`, `pass()`, `section()`, `readOptions()`, `call()`, `update()`,
`updateSection()`, and `continueOnError()`. Property access is rejected; use the variable accessors.

Configuration text is line-oriented. Blank lines and `#` comments are ignored.
`define key value` stores a variable; `config /path key=value ...` adds a
configuration entry; `ignore /path key=value ...` excludes matching entries;
and `pass /path key=value ...` permits only matching entries when pass rules
exist for that path. Values may contain `{{variable}}` placeholders. `update()`
calls `set($path, $attributes)` on its router argument in configuration order.
`section($alias, $path, $type)` registers a path. `readOptions()` optionally
sets the print `.proplist` and ordered query words for that section; without it,
the synchronizer keeps using `getAll($path)`. `updateSection()` applies
only entries for that path. Parsing or connection failure returns `false` and
emits an ERROR event to the optional handler.

Mutation failures stop reconciliation by default. `continueOnError(true)`
allows later records and sections to be processed after mutation failures;
`update()` returns `true` in that mode when processing completes, even if
mutations failed. Callers receive ERROR events for those failures. Read failures
still stop reconciliation and return `false`. Only the internal failure flag is
reset at the start of update(); caller-owned collectors are managed by callers.

Classes marked `@internal`, including `Protocol\SentenceWords` and the
`Synchronization` helpers, are implementation details outside this public
contract. Api, RouterOS, ConfigurationSynchronizer and the
SynchronizationEvent callback DTO are supported public types.
