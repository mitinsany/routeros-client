# Synchronization events

Configure an optional consumer with setEventHandler($callback). It receives one
MitinSany\RouterOS\Synchronization\SynchronizationEvent synchronously for each
reported operation, skip or error. Passing null detaches it; a new handler
replaces the old one. Invalid handlers throw InvalidArgumentException.

```php
use MitinSany\RouterOS\Enum\SynchronizationEventType;
use MitinSany\RouterOS\Synchronization\SynchronizationEvent;

$sync->setEventHandler(function (SynchronizationEvent $event) {
    if ($event->getType() === SynchronizationEventType::ERROR) {
        error_log(sprintf(
            'RouterOS error at %s: %s',
            $event->getPath(),
            $event->getMessage()
        ));
    }
});
```

The DTO is final and exposes only getters:

| Method | Data |
| --- | --- |
| getType() | ADD, SET, REMOVE, MOVE, IGNORE, NO_PASS or ERROR |
| getPath() | RouterOS section, or null for general validation errors |
| getId() | Record ID when available, otherwise null |
| getBeforeId() | Destination record ID for a successful move, otherwise null |
| getOperation() | Failed mutation operation, otherwise null |
| getMessage() | Diagnostic text, otherwise null |

Types and operations are string constants before PHP 8.1 and native enum cases
from PHP 8.1. On native enum branches, use the case's value when a string is
needed for formatting. The DTO does not contain configuration attributes.
RouterOS diagnostic text is passed through rather than prefixed with a
library-defined log format. A read failure has an ERROR type and path, but no
mutation operation.

The synchronizer stores only the consumer and a failure flag. It retains no
events, formatted logs or error lists. Without a consumer, reporting is
discarded; update results and continueOnError behavior are unchanged. The
handler's return value is ignored. Exceptions from the handler propagate and
stop subsequent work; an operation already performed is not undone or retried.

## Breaking migration

getLogs() and getErrors() are removed. Attach a handler before configuring or
running synchronization, so validation errors are observable too. Store events
in application code only when needed:

```php
$events = [];
$sync->setEventHandler(function (SynchronizationEvent $event) use (&$events) {
    $events[] = $event;
});
```

The library does not clear the caller's collection on update(). Clear or rotate
it in application code. Each event is delivered immediately, including events
before a later failure. The update() failure flag resets for each run;
continueOnError(true) still permits mutation failures, while read failures
remain terminal. Event-handler failures are not RouterOS mutation failures.
