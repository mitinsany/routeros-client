# Contribution rules

Keep RouterOS protocol fixes on the oldest affected supported branch first,
then transfer reviewed commits forward in PHP version order. Preserve
wire-level behavior across branches.

Start language modernization at PHP 5.4 and proceed in version order as
described in `docs/php-evolution.md`. Public API changes are allowed on newer
PHP branches; do not add compatibility layers unless explicitly requested.
Every user-visible code change must update `CHANGELOG.md` in the same commit.
Mark breaking changes and provide migration examples. Before committing, review
the diff for changes in accepted inputs, return types, exceptions, properties
and warnings, and document any changes to that public contract.

Do not add application integration, database access, licensing checks, worker
logic, deployment configuration, or credentials to this package. The package
contains only RouterOS protocol and configuration-synchronization code.

Run the Docker checks documented in `docs/branching.md` before publishing.
Use the isolated Composer container for dependency installation.

Connection state belongs to Api. Keep connected private on every PHP branch;
expose isConnected() for inspection. Do not introduce a writable public flag or
a magic compatibility property. Protected members are for intentional subclass
extension points, not a default for all internal state.

Do not expose public mutable properties or use another object's properties.
Settings use getters/setters; connection state, diagnostics and result lists
use inspection methods only. Keep raw socket access internal. Test adapters
must expose the same inspection contract as the real client.

Run php tools/check-phpdoc.php when changing source contracts. Keep documented
parameters aligned with signatures, and review returned data and propagated
exceptions against the implementation; the audit checks completeness, not semantics.

Follow docs/releases.md for stable series allocation and immutable tags.
Record real release dates and tag versions only when preparing an authorized release.
