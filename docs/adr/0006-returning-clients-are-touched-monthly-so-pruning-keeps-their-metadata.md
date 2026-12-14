# Returning clients are touched monthly, so pruning keeps their metadata

In 2.0, every row of `setono_client__metadata` has a `created_at` and an `updated_at`, and `setono:client:prune-metadata` deletes the rows whose `updated_at` is older than the client cookie's lifetime plus 32 days. A write of changed metadata sets `updated_at`. A returning client's metadata may not change for months, while its client cookie is written on every response, so `StoreClientSubscriber` also calls `MetadataStoreInterface::touch()` on a returning client's first request of each calendar month (UTC), as the `lastSeenAt` of the request's client cookie tells. `touch()` sets `updated_at` without loading the metadata and creates no row. The subscriber skips new clients, which have no row yet (that also skips every request from a bot that keeps no cookies), a vetoed client cookie, and changed metadata, whose write sets `updated_at` anyway. When changed metadata is empty, the store deletes the row.

A client with a valid client cookie was last seen within the cookie's lifetime. Its first request in that month touched it, or a metadata write set `updated_at`, so `updated_at` is at most 31 days before its last visit. A row older than the lifetime plus 31 days can't belong to any valid client cookie, as long as the lifetime is the one the cookie got when it was written. The command works the lifetime out when it runs, in PHP's time zone, and daylight saving time or a leap year can make it up to a day shorter then, so it adds a day: 32 days, counted in UTC so daylight saving time can't shorten them. An expiration in months, e.g. `+13 months`, can still come out up to two more days shorter, because months differ in length. Calendar months rather than "last seen more than 30 days ago", because a client that visits every day never has a `lastSeenAt` that old.

The table only grew before: a bot that triggers a metadata write on its first request leaves a row behind on every request, and nothing told those rows from a returning client's.

## Considered Options

- **Defer a new client's metadata until its client cookie comes back** (#8, and PR #11's signed pending cookie): rejected. A bot's metadata would never be stored, but it takes a second cookie, signed and capped in size, a merge of the pending metadata on the next request, and answers for a vetoed cookie on that request and for the clients a decorator makes up. A new client's row would appear only on its second request, which code that reads the row during the first request would notice. And it leaves the rows of clients that came back once and then stopped, which pruning removes too.
- **Touch a client when its metadata is read**: rejected. An application that reads a client's metadata only now and then, e.g. at checkout, would see it pruned after a year of visits that didn't read it.
- **Prune by the time of the last write alone**: rejected. It deletes the metadata of returning clients whose metadata never changed, e.g. the first click id of a client that visits every week.

## Consequences

A returning client's first request each month runs one UPDATE, even when the application doesn't use the metadata. Every other request that doesn't use the metadata still runs no query and doesn't start the connection.

A client that a decorator of `ClientContextInterface` recognizes while its client cookie is vetoed, e.g. a logged-in user without cookie consent, isn't touched: only its metadata writes update its row, so its metadata is pruned one cookie lifetime plus 32 days after its last write.

The columns have the default `CURRENT_TIMESTAMP`, so the generated migration gives the rows that exist when it runs the time of the migration on MySQL and PostgreSQL. The default uses the database session's time zone, while the store writes UTC. That only shifts those rows' first prune by hours. The command prunes the bundle's table only, through a method of `DoctrineDbalBasedMetadataStore`: `touch()` is part of the interface, but a custom store keeps its own retention.
