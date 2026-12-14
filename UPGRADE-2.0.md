# Upgrade from 1.x to 2.0

## Service ids

Every service of the bundle has its class name as id. Replace the 1.x ids:

| 1.x id | 2.0 id |
| --- | --- |
| `setono_client.client_context.cookie_based` | `Setono\ClientBundle\Context\CookieBasedClientContext` |
| `setono_client.client_context.cached` | `Setono\ClientBundle\Context\CachedClientContext` |
| `setono_client.controller.client_value_resolver` | `Setono\ClientBundle\Controller\ClientValueResolver` |
| `setono_client.event_subscriber.store_cookie` | `Setono\ClientBundle\EventSubscriber\StoreClientSubscriber` |
| `setono_client.event_subscriber.store_metadata` | `Setono\ClientBundle\EventSubscriber\StoreClientSubscriber` |

### Removed

- `setono_client.client_context.default`. Inject or decorate `Setono\ClientBundle\Context\ClientContextInterface`. Don't inject `CookieBasedClientContext`: it doesn't include `CachedClientContext`, so a request without a client cookie would get a new client on every call, and none of them would match the client cookie.

## Current client and client cookie

The current client is now the source of truth for the client id, and the client cookie follows it. `CookieBasedClientContext` recognizes the client by the client cookie, `CachedClientContext` gives a request one client, and the bundle reads and writes the client cookie internally.

### Removed

- `Setono\ClientBundle\CookieProvider\CookieProviderInterface`, `RequestBasedCookieProvider` and `CachedCookieProvider`, with the services `setono_client.cookie_provider.default` and `setono_client.cookie_provider.cached`. To read the client cookie's timestamps, parse the cookie of the request yourself:

  ```php
  use Setono\Client\Cookie;

  $value = $request->cookies->get('setono_client_id'); // or the cookie name you configured
  if (is_string($value) && '' !== $value) {
      try {
          $cookie = Cookie::fromString($value);
          // $cookie->clientId, $cookie->firstSeenAt, $cookie->lastSeenAt
      } catch (\InvalidArgumentException) {
          // not a valid client cookie
      }
  }
  ```

  The bundle also ignores a client cookie whose client id is empty, longer than 255 bytes or not UTF-8.
- `Setono\ClientBundle\Context\DefaultClientContext`. `CookieBasedClientContext` now gives a request without a valid client cookie a new client itself.
- `Setono\ClientBundle\EventSubscriber\StoreCookieSubscriber` and `StoreMetadataSubscriber`. `StoreClientSubscriber` replaces both.
- The dependency on `symfony/service-contracts`.

### Changed

- `CookieBasedClientContext` no longer decorates another client context.
- `CachedClientContext` no longer implements `Symfony\Contracts\Service\ResetInterface`, and it is no longer tagged `kernel.reset`. It keeps the client per request instead, and listens to `kernel.terminate` to keep it for that event's listeners.
- The constructors of `CookieBasedClientContext` and `CachedClientContext` changed. The bundle's service definitions wire them.
- `StoreClientSubscriber` stores the client cookie and then the metadata on `kernel.response` with priority -1000, like Symfony's session listener stores the session. In 1.x, the client cookie was stored with priority 0 and the metadata on `kernel.finish_request`. So a request that ends without a response no longer stores metadata, and a change to the metadata in a `kernel.response` listener with a lower priority, or in a `kernel.finish_request` listener, is no longer stored. A `kernel.response` listener that runs before it and stops the event's propagation skips both the client cookie and the metadata, and then `kernel.terminate` listeners get the current client only if something asked for it during the request. In 1.x, `kernel.finish_request` stored the metadata and filled that cache whatever `kernel.response` did.
- The client cookie always holds the client id of the current client, i.e. what `ClientContextInterface::getClient()` returns, decorators included. In 1.x, a request with a client cookie kept the cookie's client id. When the ids differ, the client cookie gets the current client's id with fresh first and last seen timestamps.
- Storing the client cookie throws a `LogicException` when the current client's id is empty, longer than 255 bytes or not UTF-8, because the next request couldn't read it back.
- When a `PreStoreCookieEvent` listener vetoes the client cookie of a new client, i.e. a client whose client id was made up for the request, like the one a request without a valid client cookie gets, the bundle doesn't store its metadata either, because no later request could recognize the client. The metadata of a client recognized by its client cookie, or by your decorator of `ClientContextInterface`, is still stored. If your decorator makes up client ids that no later request could recognize, e.g. random ones, extend `AbstractClientContext` and create those clients with `newClient()`, and the bundle treats them the same way.
- Outside a request (console commands, workers), every `getClient()` call returns an anonymous client of its own. In 1.x, the first one was kept until the container was reset. Listeners of `kernel.terminate` still get the request's current client, as in 1.x.

### Decorating the client context

Decorate `Setono\ClientBundle\Context\ClientContextInterface`, e.g. with `#[AsDecorator(ClientContextInterface::class)]`. You no longer need to pick a priority or implement `ResetInterface`. Don't decorate `CachedClientContext` itself, because Symfony would move its `kernel.terminate` listener to your decorator. `CachedClientContext` decorates the interface with priority `-1024`, so it wraps your decorator, and a request gets one client even if your decorator creates a client on every call.

## Metadata table

The bundle stores the metadata in a table that it defines itself: `setono_client__metadata`, with the columns `client_id` (VARCHAR(255), the primary key), `metadata` (JSON, nullable), `created_at` and `updated_at` (`datetime_immutable` in UTC, not nullable, with the default `CURRENT_TIMESTAMP`), and an index on `updated_at`, on DoctrineBundle's default connection. It adds the table to the schema that Doctrine generates, so `doctrine:migrations:diff` and `doctrine:schema:update` create it. The bundle has no entity anymore.

### Timestamps and pruning

The table only grew in 1.x. Now the bundle can prune the rows that no client cookie can reach anymore, e.g. those of bots and of visitors who never came back:

- Generate a migration with `doctrine:migrations:diff` and run it. It adds `created_at`, `updated_at` and the index. The default gives the rows that already exist the time of the migration, so they're pruned one cookie lifetime plus 32 days later, unless their client returns.
- Run `setono:client:prune-metadata` regularly, e.g. daily from cron or Symfony Scheduler. It deletes the rows whose `updated_at` is older than the client cookie's lifetime (`setono_client.cookie.expiration`) plus 32 days, and prints how many it deleted. It prunes only the bundle's table: a metadata store of your own keeps its own retention.
- The bundle now requires `symfony/console`.

### Removed

- `Setono\ClientBundle\Entity\Metadata` and `Setono\ClientBundle\Entity\MetadataInterface`, with their Doctrine mapping.
- The `metadata_class` option, with the parameter `setono_client.metadata_class`. If you configured a class of your own, copy its rows into `setono_client__metadata`. If your class mapped `setono_client__metadata` itself, remove that mapping: the bundle adds the table, and Doctrine fails to generate a schema with the table twice.
- `Setono\ClientBundle\EventListener\Doctrine\ConvertToEntityListener`, with the service `setono_client.event_listener_doctrine.convert_to_entity`. The bundle no longer listens to Doctrine's `loadClassMetadata`.
- The dependencies on `setono/doctrine-orm-trait` and `doctrine/persistence`.

### Changed

- The client id column is `client_id`. In 1.x, its name came from your Doctrine naming strategy. Under the Flex recipe's strategy (`doctrine.orm.naming_strategy.underscore_number_aware`), it already is `client_id`, and your schema doesn't change. Under DoctrineBundle's default strategy, which Sylius-Standard uses, it's `clientId` (`clientid` on PostgreSQL), and your next generated migration renames it: `CHANGE clientId client_id` on MySQL, `RENAME COLUMN clientid TO client_id` on PostgreSQL. Check that the migration renames the column rather than dropping it. If it drops the column, rename it by hand first, and the generated migration won't change it.

## Metadata change tracking

The bundle requires setono/client `^1.3`, whose `Setono\Client\Metadata` tracks its own changes with `hasChanged()`. The bundle's metadata store stores metadata only when it changed, whatever `Metadata` your client context creates. Setting a key to the value and expiry it already has is not a change, so it no longer writes the row.

### Removed

- `Setono\ClientBundle\Client\ChangeAwareMetadata`. Create a `Setono\Client\Metadata` instead, and call `hasChanged()` where you called `isDirty()`.
- `Setono\ClientBundle\Client\LazyChangeAwareMetadata`. Create lazy metadata with `Setono\Client\Metadata::lazy()`, which calls its loader on the metadata's first use. Its `hasChanged()` doesn't call the loader.
- The dependency on `symfony/var-exporter`.

### Changed

- Metadata that your client context creates, e.g. a plain `Setono\Client\Metadata`, is no longer stored on every request, only when it changed.
- When changed metadata is empty, because its last key was removed or expired, the bundle's store deletes the client's row instead of storing empty metadata. A client without a row gets empty metadata.
- In setono/client 1.2, `$client->metadata->set($key, $value)` without a TTL removes any expiry the key had, so the key never expires. With setono/client 1.1, the key kept its expiry. To keep a key expiring, pass the TTL again: `set($key, $value, $ttl)`.

## Metadata store

One service loads and stores the metadata of clients: `Setono\ClientBundle\MetadataStore\MetadataStoreInterface`. It replaces the metadata provider and the metadata persister. The interface aliases the bundle's `Setono\ClientBundle\MetadataStore\DoctrineDbalBasedMetadataStore`. Inject the interface, not `DoctrineDbalBasedMetadataStore`, which skips your decorators of the interface.

### Removed

- `Setono\ClientBundle\MetadataProvider\MetadataProviderInterface`, `EmptyMetadataProvider` and `DoctrineOrmBasedMetadataProvider`, with the services `setono_client.metadata_provider.default`, `setono_client.metadata_provider.empty` and `setono_client.metadata_provider.doctrine_orm_based`.
- `Setono\ClientBundle\MetadataPersister\MetadataPersisterInterface` and `DoctrineOrmBasedMetadataPersister`, with the services `setono_client.metadata_persister.default` and `setono_client.metadata_persister.doctrine_orm_based`.
- The fallback to a decorated metadata provider, with no replacement. `DoctrineOrmBasedMetadataProvider` asked the provider it decorated for the metadata of a client without a stored row. Now a client without a stored row gets empty metadata. A decorator of the store can't take its place: it can't tell whether a client has a stored row without loading the metadata, which would query the database on every request.

### Changed

- The constructors of `CookieBasedClientContext` and `StoreClientSubscriber` take a `MetadataStoreInterface`. The bundle's service definitions inject the interface into both, so a decorator of the store loads and stores the metadata of every request.
- `MetadataStoreInterface` has a third method, `touch(string $clientId): void`. `StoreClientSubscriber` calls it on the first request of each calendar month from a returning client whose client cookie it stores and whose metadata didn't change, so pruning keeps the client's metadata. That's one UPDATE a month per returning client, on a request that doesn't use the metadata otherwise. Implement it in a store of your own, and pass it on in a decorator of the interface.
- The store reads and writes the metadata with DBAL and starts no entity manager. It no longer flushes your entity manager, so it no longer writes the changes your application didn't flush, and an INSERT that fails because a concurrent request inserted the row first no longer closes your entity manager. Your Doctrine listeners don't see its writes.
- When a concurrent request inserted a client's row first, the store's write updates that row with its own metadata, so the request that stores last wins, as it does when the row exists. Before, the first INSERT won.

### Porting a custom provider or persister

Implement `MetadataStoreInterface`, which does both, and decorate `Setono\ClientBundle\MetadataStore\MetadataStoreInterface`, e.g. with `#[AsDecorator(MetadataStoreInterface::class)]`. The bundle calls `load()` on every request with a client cookie and `store()` at the end of every main request, so an implementation must keep the rules of the interface:

- `load(string $clientId): Metadata` takes the place of `MetadataProviderInterface::getMetadata()`. It returns metadata that doesn't read your storage until it's used, e.g. with `Setono\Client\Metadata::lazy()`.
- `store(Client $client): void` takes the place of `MetadataPersisterInterface::persist()`. It stores the metadata only when it changed (`$client->metadata->hasChanged()`), and it doesn't load metadata that was never used to find out. `hasChanged()` never loads metadata that `Metadata::lazy()` made.
- `touch(string $clientId): void` is new. It records that the client is still in use, if your storage prunes, and otherwise does nothing. It stores no metadata for a client without any, doesn't load the metadata, and stays cheap.

A decorator that ports only a provider passes `store()` and `touch()` on to the decorated store, and one that ports only a persister passes `load()` and `touch()` on. A decorator of the bundle's store can call `hasChanged()` on the metadata it gets, e.g. to also write changed metadata elsewhere: the bundle's store makes its metadata with `Metadata::lazy()`, so asking costs no query.