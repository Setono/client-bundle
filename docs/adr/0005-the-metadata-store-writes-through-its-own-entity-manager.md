# The metadata store writes through its own entity manager

In 2.0, `DoctrineOrmBasedMetadataStore::store()` writes changed metadata through a new `EntityManager`, on the connection, `Configuration` and `EventManager` of the entity manager that manages the metadata class. It finds the client's row or creates one, sets the metadata, flushes, and drops the entity manager, whose unit of work only ever holds that row. Before, the store flushed the application's entity manager, usually the default one, at `kernel.finish_request`. `flush()` writes the whole unit of work, so the store also wrote every change the application made to its managed entities without flushing it, e.g. the half-done changes of a controller that threw (#16). And when a concurrent request had inserted the client's row first, the failed INSERT closed the application's entity manager, so anything later in the request that used it failed. Now it closes only the store's entity manager, and the concurrent row still wins.

Sharing the `Configuration` and `EventManager` keeps the entity semantics of a custom `metadata_class`: its mapping, constructor, lifecycle callbacks and entity listeners, and the application's listeners, all run as before. `load()` still reads through the application's entity manager.

## Considered Options

- **Write the row with DBAL** (`UPDATE`, then `INSERT` if no row was updated): rejected. `MetadataInterface` doesn't name the fields, and an INSERT would skip a custom `metadata_class`'s extra mapped fields, its constructor and its callbacks.
- **An entity manager that the application configures for the bundle**: rejected. The default would stay unsafe.
- **Keep one private entity manager, or share it with `load()`**: rejected. It would keep state across requests in long-running processes.

## Consequences

A write costs one more SELECT, because the store's entity manager doesn't have the row that `load()` found. The application's copy of that row isn't refreshed after the write. The application's Doctrine listeners see the flush of a second entity manager. The store's entity manager enables none of the application's SQL filters, so it finds a row that a filter hides from `load()`. The write runs on the application's connection, so it joins any transaction the application has open.
