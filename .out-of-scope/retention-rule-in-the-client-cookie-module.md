# The retention rule in the client cookie module

The monthly touch and the prune cutoff stay where they are: `StoreClientSubscriber` decides when a returning client is touched, and `PruneMetadataCommand` works out the cutoff from the client cookie's lifetime. `ClientCookieJar` doesn't answer "is this the client's first request of the calendar month?" or "before when can no valid client cookie's row have been updated?", and no separate retention module does either.

## Why this is out of scope

Both halves rest on the invariant in ADR-0006: a reachable row's `updated_at` is at most 31 days before its client's last visit, so a row not updated within the cookie's lifetime plus 32 days belongs to no client cookie. Moving both halves into one class would put them side by side. It was decided against when the monthly touch was built (PR #43), and again when #51 proposed it:

- The touch is a decision about what a request writes to storage. `StoreClientSubscriber` already owns the other facts that decide it: the veto, the new client and whether the metadata changed. `ClientCookieJar` owns the cookie's name, format, validation and expiry, not storage.
- The risk the move addresses, a touch cadence that drifts from the prune margin without a failing test, is covered by a test instead: a client last seen at the last second of the previous calendar month must be touched. That case fails for a rolling window such as "last seen more than 31 days ago", which never touches a client who visits every day (#53).
- The move wouldn't make the rule testable across dates end to end. setono/client's `Cookie`, Symfony's `Cookie` and BrowserKit read the system time themselves, and BrowserKit drops a cookie whose expiry is in the past, so a clock in the bundle can't make a functional test walk across a month.

A custom `MetadataStoreInterface` keeps its own retention; `prune()` stays off the interface.

## Prior requests

- #51: "Keep the retention rule in one module: the monthly touch and the prune cutoff"
