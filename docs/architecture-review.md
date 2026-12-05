# Architecture review

This review starts from the PHP 5.4 baseline. New language syntax does not
replace ownership rules or a consistent protocol contract. The review combines source inspection with scripted-transport reproductions,
without accessing a router.

## Implemented: connection flag ownership

`Api` opens the transport, authenticates and disconnects it. Its `connected`
flag is private on every PHP branch. Callers inspect it with `isConnected()`;
only client methods change it. Subclasses do not need write access to this flag.
This is a breaking change: replace property reads with the method, and remove
property writes. The getter is local state, not a remote liveness check.

## Implemented: property access

Client and synchronizer properties now use accessors. Settings have getter/setter
methods; client errors and connection state have inspection methods only.
Synchronization events are delivered to a callback without internal log arrays. Raw
socket exposure is removed. Timeout changes apply to the active transport as
well as future connections. Magic variable access is replaced by explicit
variable methods. See public-contract.md for the migration table.

## High priority: transport lifecycle

`Api::connect()` can assign `false` to transport when creation fails, but
`disconnect()` and `getTransport()` only reject `null`. A failed connection
followed by `disconnect()` produces a fatal call to `close()` on a non-object
on PHP 5.4. Transport should have one absent state, and closing should be safe
before connection, after failure, and repeatedly.

After a successful login followed by a command returning `!fatal`, the command
returns `false`, but the connection flag remains true and the transport remains
open. Terminal protocol failures and transport failures need explicit lifecycle
rules; a normal `!trap` must not automatically invalidate a usable connection.
The property visibility change does not fix these lifecycle problems.

## High priority: command results and synchronization

`Api::parseResponse()` drops `!done` attributes and `RouterOS::mutate()` reduces
success to a boolean. Thus `RouterOS::add()` returns `true` even when the wire
reply includes `=ret=*new`. `ConfigurationSynchronizer::addMissing()` accepts a
new ID string, and its recording fake returns one. The fake and real client
therefore expose different effective contracts.

For current order `[B, A]` and desired order `[X, A, B]`, the real client adds X
before A, then moves A before B. This leaves `[A, B, X]` even though update
reports success. Preserve completion attributes in an internal command result,
define how synchronization obtains new IDs, and test synchronization through
the actual RouterOS client as well as the recording fake. Changing add's public
return value requires a documented API decision.

## High priority: asynchronous dispatch

`RouterOS::dispatch()` calls `Api::read(false)`, which buffers until `!done` or
`!fatal`. An individual tagged `!re` is not delivered immediately. With a
scripted `!re` followed by exhausted transport, dispatch returns false and no
callback receives that already-read event. A long-running listen stream needs
sentence-level dispatch, without waiting for command completion. Tags must
also isolate simultaneous requests.

The asynchronous request path registers a callback before writing, outside
the synchronous exception handler. A failed write can throw and retain a
callback that cannot complete. Define one failure and cleanup contract.

## Member visibility

- Private: owned connection state, socket/transport implementation, callback
  registry, synchronization rules and indexes. A public socket lets a caller
  close the connection behind the client's back.
- Protected: deliberate extension hooks such as transport creation. Merely
  making all fields protected lets subclasses violate the same invariants.
- Public methods: commands, connection lifecycle, validated settings and
  inspection of results/errors. Avoid writable public state as a substitute
  for these methods.

Port/timeout/readOnly are settings, while errors and synchronization logs are
outputs. Settings have accessors, client errors have inspection methods, and
synchronization diagnostics go to the caller's event handler. Broader setting
validation remains future work.

The transport field remains protected for now as an existing extension seam used by test subclasses. Introduce a transport interface and explicit
injection/factory boundary before making it private; keep real and fake
implementations on the same contract. This is possible in PHP 5.4.

## Lower priority cleanup

- attempts, delay, hostname, showIgnored and currentContext have declarations
  but no implementation reads. Remove or implement them through a deliberate
  documented API change.
- changeArrayKeyName() currently returns the original array unchanged and
  exposes an unnecessary by-reference parameter; parseResponseForSmarty() is
  only an alias. Review whether these names belong in the new public API.
- ConfigurationSynchronizer combines file parsing, variable substitution,
  reconciliation and execution. Separate the parsing adapter from the
  reconciliation core after the protocol/result contracts are stable.
- readOnly guards helper mutations, but inherited command()/write() can still
  send mutations. Document its scope or define a genuinely restricted client
  interface; do not present the existing flag as an access-control guarantee.

These findings are review results, not claims that all proposed changes are
implemented. Fix behavioral defects on php5 with failing regression tests
first, then transfer them forward. Apply language-specific types only after
the common ownership and result contracts are correct.
