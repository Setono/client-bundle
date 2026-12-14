# Concurrent writes of a client's metadata are last-write-wins

In 2.0, when two concurrent requests of one client both store changed metadata, the request that stores last wins, for the whole metadata. The store writes a client's whole metadata, so the other request's changes are lost, even when the two requests changed different keys. That includes a request that only read the metadata and dropped an expired key, which is changed metadata (ADR-0002): it stores the metadata it loaded, and when that leaves the metadata empty, it deletes the row along with what a concurrent request just stored.

When the client has no row yet, the UPDATE of both requests finds none, and the INSERT of the request that comes second fails with a unique violation. The store then runs its UPDATE once more, on the row that the other request inserted, so the request that stores last wins here too. Before, the first INSERT won and the other request's metadata was dropped (#5). The retry doesn't loop: MySQL counts no row for an UPDATE that changes nothing, so the first UPDATE can miss a row that exists, and then the retry counts none either.

The race needs two requests of the same returning client that run concurrently between the metadata's first use and the response, and that both change the metadata. Symfony's Redis and Memcached session handlers make the same trade-off for the session.

## Considered Options

- **Optimistic locking with a version column** (proposed in #5): rejected. A request that loses must load the metadata again, apply its own changes to it and retry. So setono/client would have to expose a request's changes and tell a dropped expired key from a removed one, the store would need a retry loop, and the table a new column.
- **Merge per key under a row lock**: rejected. It needs the same changes in setono/client, and every write becomes a transaction that locks the row, reads it, merges and writes, instead of a single UPDATE.
- **First INSERT wins**, the previous behavior: rejected. It resolves a concurrent INSERT the other way from a concurrent UPDATE, so which request's metadata is kept depends on whether the row existed before the two requests.

## Consequences

For a client with concurrent requests, a key that one request set can go missing, and a key that one request removed can come back. When a concurrent request inserted the row first, a write runs one more UPDATE. Everything else stays: unchanged metadata runs no query, a write whose row exists is a single UPDATE, and changed metadata that is empty deletes the row.

Inside a transaction of the application, the retry works where DBAL uses savepoints: the failed INSERT rolls back to its savepoint. Where DBAL uses none, the application's transaction can't commit anyway (ADR-0005), and on PostgreSQL the retry throws, out of `StoreClientSubscriber`, because the database aborted the transaction.
