# The metadata store owns its table and uses DBAL

In 2.0, the metadata store reads and writes the metadata of clients with DBAL, in a table that the bundle defines: `setono_client__metadata`, with `client_id` (VARCHAR(255), the primary key) and `metadata` (JSON, nullable), on DoctrineBundle's default connection. A listener on the ORM's `postGenerateSchema` event adds the table to the schema of the entity managers on that connection, so `doctrine:migrations:diff` and `doctrine:schema:update` create it. The bundle has no entity and no `metadata_class` option. Symfony keeps its own tables on the application's connection this way: sessions, cache, locks, Messenger and remember-me tokens.

Before, the store wrote through the application's entity manager. `flush()` writes the whole unit of work, so the store also wrote every change the application made to its managed entities without flushing it, e.g. the half-done changes of a controller that threw (#16). And when a concurrent request had inserted the client's row first, the failed INSERT closed the application's entity manager. The first fix, #38, kept the ORM and wrote through a new entity manager per write.

## Considered Options

- **A new entity manager per write**, on the application's connection, configuration and event manager: rejected. It kept full entity semantics for a custom `metadata_class`, which no public code uses, at the price of an entity manager built by hand outside DoctrineBundle, the application's flush listeners running on every metadata write, a SELECT before every write, and relying on `getEventManager()` returning an `EventManager`, which ORM 3.7 deprecated.
- **Keep the entity mapping as the table's schema, and read and write with DBAL**: rejected. The mapping takes the id column's name from the application's naming strategy, so the store would read the table's names from the ORM's class metadata at runtime, and the bundle would keep an entity that it never uses as one.
- **Two schema code paths, for DBAL before and from 4.5**, like Symfony's listeners: rejected. CI runs Infection on the highest dependencies only, so the mutants of the other path would escape the 100% MSI gate, the reason ADR-0003 rejected code paths per version. The listener uses the schema API of DBAL before 4.5, which DBAL 4.5 deprecates through doctrine/deprecations, silent unless the application enables it. It moves to `Schema::edit()` when the bundle requires DBAL ^4.5.

## Consequences

A table created under DoctrineBundle's default naming strategy, e.g. in a Sylius-Standard shop, has the column `clientId` (`clientid` on PostgreSQL), and the application's next generated migration renames it to `client_id`. Under the Flex recipe's naming strategy, the table doesn't change. An application with a custom `metadata_class` moves its rows into the bundle's table.

The bundle starts no entity manager, so it can't flush the application's changes or close its entity manager, and the application's Doctrine listeners don't see its writes. A write is an UPDATE, and an INSERT when no row matched. The INSERT runs in a transaction: inside a transaction of the application it rolls back to a savepoint when it fails, where DBAL uses savepoints (always in DBAL 4, with `use_savepoints` in DBAL 3). Otherwise PostgreSQL aborts the application's transaction, as it did when the ORM's flush failed.
