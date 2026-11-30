# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A Symfony bundle (`setono/client-bundle`) that integrates the `setono/client` library into a Symfony app to **track users between visits**. It stores a cookie (`setono_client_id` by default) holding a client id plus first/last-seen timestamps, and optionally persists per-client key/value **metadata** to a database table. Metadata is lazy: nothing is queried or written unless the application actually reads or mutates it.

This is a library/bundle — there is no runnable application here. It is exercised through its test suite and consumed by host Symfony apps.

## Commands

PHP 8.1+ is required (CI runs 8.1 and 8.2). Use the `8.1`/`8.2` shell switchers if needed. The dev tooling is the individually-pinned set from `setono/code-quality-pack` (inlined into `require-dev` rather than depending on the meta-package); PHPUnit is held at `^10.5` so PHP 8.1 stays supported (PHPUnit 11 needs 8.2).

- Tests: `composer phpunit` (or `vendor/bin/phpunit`) runs both suites; pick one with `--testsuite unit` or `--testsuite functional`
  - `tests/Unit`: isolated classes with Prophecy doubles.
  - `tests/Functional`: the bundle inside a real Symfony app (`tests/Functional/App/Kernel.php`: FrameworkBundle + DoctrineBundle + DAMA DoctrineTestBundle + this bundle), driven over HTTP with `KernelBrowser` against a SQLite database. `tests/bootstrap.php` creates the schema once per PHPUnit process, and DAMA's PHPUnit extension (registered in `phpunit.xml.dist`) runs every test in a transaction that it rolls back. So tests must not run DDL: MySQL commits a transaction on DDL. To check which queries a request ran, read DoctrineBundle's debug data holder (see `MetadataTest::getExecutedQueries()`). Extend `FunctionalTestCase`, which rethrows exceptions instead of rendering error pages and has helpers to read the stored metadata. Every request gets a new container, like PHP-FPM. The kernel always runs in the `test` environment with debug on, whatever `APP_ENV`/`APP_DEBUG` say (the Symfony CLI's `php` sets `APP_ENV=dev`). It has a second connection and entity manager, `other`, to show that the bundle's table belongs to the default connection only. It disables DoctrineBundle's controller resolver, which asks every entity manager whether a controller argument's class is an entity and so starts them. The default connection's `wrapper_class` is `tests/Functional/App/Doctrine/ConcurrentInsertConnection.php`, which simulates a concurrent request inserting the client's row between the store's UPDATE and INSERT. Its cache, log and database live in `sys_get_temp_dir()/setono-client-bundle-<hash of the checkout><TEST_TOKEN>/`, so nothing is generated in the repo, and neither two checkouts nor parallel Infection processes share a container or a database. The bootstrap also removes the cached container, because Infection swaps in mutated code without changing file times. Set `SETONO_CLIENT_BUNDLE_DATABASE_URL` (not `DATABASE_URL`, on purpose) to run against another database: the bootstrap drops the bundle's table in it, and all Infection processes share it, so run Infection with `--threads=1` then.
- Single test: `vendor/bin/phpunit --filter after_loading_the_correct_parameter_has_been_set` or by path `vendor/bin/phpunit tests/Unit/DependencyInjection/SetonoClientExtensionTest.php`
- Static analysis: `composer analyse` (PHPStan at `level: max`, config in `phpstan.neon.dist`; auto-loads the doctrine/symfony/phpunit/strict-rules extensions via `phpstan/extension-installer`)
- Check style: `composer check-style` (ECS, Sylius Labs ruleset)
- Fix style: `composer fix-style`
- Mutation testing: `composer infection` (config in `infection.json.dist`; needs a coverage driver — pcov/xdebug). CI gates on `--min-msi=100 --min-covered-msi=100`, and the config ignores no mutants.
- Dependency analysis: `vendor/bin/composer-dependency-analyser` (no composer script; see `composer-dependency-analyser.php`)
- Rector (dry-run): `vendor/bin/rector process --dry-run` (config in `rector.php`, `withPhpSets(php81: true)`; not run in CI)

CI (`.github/workflows/build.yaml`) additionally runs `composer validate --strict` and `composer normalize --dry-run` across the PHP 8.1/8.2 × Symfony 6.4/7.0 matrix. The unit test jobs run on SQLite; the PHP 8.1 lowest one pins `doctrine/orm ~2.17.0`, because Composer's lowest dependencies otherwise resolve ORM 3.0. The database test jobs run the suite against MySQL 8.4 and PostgreSQL 16 service containers, with the lowest and the highest dependencies, through `SETONO_CLIENT_BUNDLE_DATABASE_URL`.

Branches: `2.x` (the default) is the next major and may break BC; `1.x` is the 1.x maintenance line. The Roave BC check (`.github/workflows/backwards-compatibility-check.yaml`) runs on PRs into `1.x` and skips PRs into `2.x` until 2.0.0 is released.

> Local note (PHP 8.4): the transitive dev dep `thecodingmachine/safe` emits a flood of implicit-nullable `E_DEPRECATED` notices on PHP 8.4 (they don't exist on CI's 8.1/8.2). This is harmless for PHPStan/PHPUnit but breaks Infection's initial test run — run it with `vendor/bin/infection --initial-tests-php-options="-d error_reporting=24575"` locally on 8.4.

## Architecture

The core abstraction is `ClientContextInterface::getClient(): Client`. Controllers obtain the current `Setono\Client\Client` either by autowiring `ClientContextInterface`, or — more commonly — by type-hinting `Setono\Client\Client` directly on a controller argument, which `Controller/ClientValueResolver` resolves via the context.

### Service wiring (decoration)

The client context is built with **Symfony service decoration** in `config/services.xml`. Higher `decoration-priority` is applied first and ends up *innermost*; the decorated id resolves to the outermost decorator. Understanding the resolution order is essential before changing any service wiring:

- **Client context**: runtime order outermost→innermost: `CachedClientContext` → the application's decorators → `CookieBasedClientContext`, which the interface aliases. The current client is the source of truth for the client id; see `docs/adr/0001-the-current-client-is-the-source-of-truth-for-the-client-id.md`.
  - `CachedClientContext` decorates the **interface alias** `ClientContextInterface` at priority `-1024`, so it wraps every application decorator of the interface (e.g. `#[AsDecorator(ClientContextInterface::class)]`). It gives a request one client, even when a decorator creates a client on every call. `tests/Functional/DecoratedClientContextTest.php` covers it with such a decorator (`tests/Functional/App/Context/QueryParameterClientContext.php`). It keeps the clients in a `WeakMap` keyed by the main `Request` object, so it needs no `kernel.reset` in long-running runtimes (FrankenPHP worker mode, RoadRunner; `tests/Functional/LongRunningProcessTest.php`). Don't key by `spl_object_hash()`: PHP hands a freed request's handle to the next request. Without a request it passes every call on. Any new service that holds per-request state should key it by the request object the same way.
  - Injecting `CookieBasedClientContext` skips `CachedClientContext`, which decorates the interface alias, so a request without a cookie would get a new client on every call. Inject the interface. The bundle's own consumers (`StoreClientSubscriber`, `ClientValueResolver`) do.
  - `CookieBasedClientContext` reads the client cookie of the main request with `Cookie/ClientCookieJar`. A valid cookie gives `Client(cookieId, metadataStore->load(...))`; otherwise it's a new client, `new Client()`, with empty metadata, made with `AbstractClientContext::newClient()`, which it extends. `newClient()` adds the client id to the list in the main request's attribute `ClientContextInterface::NEW_CLIENT_IDS_ATTRIBUTE`, as the interface asks of every client context that makes up a client id. `newClient()` is the attribute's only writer, and `StoreClientSubscriber` its reader, which expects a list: a non-array value makes `ParameterBag::all()` throw. The test app's `MadeUpClientContext` extends `AbstractClientContext` to make up client ids of its own (`DecoratedClientContextTest`). Without a request, every call gets an anonymous client that is never stored.
  - `CachedClientContext` is also a `kernel.terminate` subscriber. Symfony pops the request before it dispatches `kernel.terminate`, so a listener at priority 2048 keeps the request being terminated, through a `WeakReference`, and one at -2048 drops it. `CachedClientContext` uses that request as the key while the stack is empty, so terminate listeners get the request's current client (`tests/Functional/KernelTerminateTest.php`). They get it from the cache: `StoreClientSubscriber` asks for the current client on `kernel.response` of every main request, and Symfony dispatches `kernel.terminate` only after a response. A `kernel.response` listener before it that stops propagation skips that call, and then the cache is filled only if something else asked during the request. `CookieBasedClientContext` only reads the `RequestStack`, so a cache miss during terminate would give an anonymous client.
  - Because of that subscriber tag, don't decorate `CachedClientContext` itself: Symfony moves a decorated service's tags to its decorator, so the container fails to compile ("must implement EventSubscriberInterface"). Decorate the interface.
- **Metadata store**: one seam, `MetadataStore/MetadataStoreInterface` (`load()` and `store()`), with no decoration in the bundle: the interface aliases `DoctrineDbalBasedMetadataStore`. `CookieBasedClientContext` and `StoreClientSubscriber` inject the interface, so an app's decorator of the interface handles both loading and storing (`tests/Functional/DecoratedMetadataStoreTest.php` with `tests/Functional/App/MetadataStore/TraceableMetadataStore.php`). Injecting `DoctrineDbalBasedMetadataStore` would skip that decorator.

`Cookie/ClientCookieJar` (`@internal`) owns everything about the client cookie: its name, format, validation (a non-empty UTF-8 client id of at most 255 bytes) and expiry. `read()` returns null for a missing or invalid cookie. `write()` stores the current client's id, keeps `firstSeenAt` only when the request's cookie holds the same id (otherwise fresh timestamps), and throws a `LogicException` for a client id that `read()` would reject.

### Request lifecycle

- `EventSubscriber/StoreClientSubscriber` (on `kernel.response`, priority -1000) stores the current client of every main request with the response, like Symfony's session listener stores the session, and late like it, so earlier `kernel.response` listeners can still change the metadata. It dispatches `Event/PreStoreCookieEvent` (an app can set `$store = false` to veto), writes the client cookie with `ClientCookieJar::write()`, then calls `MetadataStoreInterface::store()`. When the cookie is vetoed and the current client is a new client (its id is in `ClientContextInterface::NEW_CLIENT_IDS_ATTRIBUTE`; by id, so a decorator that passes the inner client through or rebuilds it still counts), it skips the metadata too, because no later request could recognize that client. A request that ends without a response stores nothing. The cookie is set `HttpOnly(false)` on purpose so client-side JS can read it.

### Lazy metadata (why writes are cheap)

`setono/client`'s `Metadata` tracks its own changes: `hasChanged()` turns true once a call alters a value or an expiry, including dropping an expired key, and never resets (`docs/adr/0002-metadata-tracks-its-own-changes-in-setono-client.md`). The interface docblock makes two rules the contract of every store: `load()` doesn't touch storage until the metadata is used, and `store()` stores only changed metadata. `MetadataStore/DoctrineDbalBasedMetadataStore` keeps them. It gets DoctrineBundle's default connection as a `service_closure`, so a request that doesn't use the metadata doesn't even start the connection (`MetadataTest::hasStartedTheDatabaseConnection()`). `load()` returns `Metadata::lazy()` metadata (setono/client 1.3) whose loader selects the client's row on first use. `docs/adr/0003-metadata-loads-lazily-in-setono-client.md` says why it's not a lazy ghost or a native lazy object. A client without a row, or with a NULL `metadata` (rows stored before 2.0), gets empty metadata, with no fallback (`UPGRADE-2.0.md`). `store()` **short-circuits** when the metadata hasn't changed. `hasChanged()` never calls the loader, so the store and any decorator of it can ask without a query. The test app's `TraceableMetadataStore` asks on every request, so the no-query tests cover decorators too. This is what makes "lazy loaded metadata" in the README real: no connection and no query unless the app touched metadata. The store has functional tests only, no doubles of the connection. SQLite hides how MySQL and PostgreSQL handle its SQL, so CI's database test jobs run them against both; locally, point `SETONO_CLIENT_BUNDLE_DATABASE_URL` at a container when you change the store.

The store reads and writes with DBAL and starts no entity manager, so it never flushes the application's unflushed changes (`docs/adr/0005-the-metadata-store-owns-its-table-and-uses-dbal.md`, `MetadataTest::it_stores_metadata_without_an_entity_manager`). A write is an UPDATE, and an INSERT when no row matched. The INSERT runs in `transactional()`, so inside a transaction of the application a failed INSERT rolls back to a savepoint where DBAL uses them (always in DBAL 4, with `use_savepoints` in DBAL 3, which the test kernel sets); otherwise PostgreSQL aborts the application's transaction. A unique violation means a concurrent request inserted the row first (it wins), or MySQL counted no row for an UPDATE that didn't change it. The store writes whenever `hasChanged()` is true, so a functional test sees a wrong write as an UPDATE or INSERT in the executed queries. MySQL reorders the keys of a JSON column, so a test that checks for a missing write stores the row with its keys in another order first, like `MetadataTest::it_does_not_store_metadata_that_was_set_to_the_value_it_already_has`.

### Metadata table

The bundle has no entity. `DoctrineDbalBasedMetadataStore::configureSchema()` defines its table: `setono_client__metadata` with `client_id` (VARCHAR(255), primary key) and `metadata` (JSON, nullable). `MetadataStore/MetadataTableSchemaListener`, a `doctrine.event_listener` on `postGenerateSchema`, calls it for every entity manager, and it adds the table only when the entity manager's connection is the store's (`tests/Functional/MetadataTableTest.php`). So `doctrine:migrations:diff` and `doctrine:schema:update` create it, and `tests/bootstrap.php` creates it with the schema tool. It uses DBAL's schema API from before 4.5 on purpose: one code path for DBAL 3.7–4.x keeps Infection at 100% (ADR-0005). Don't add a `Schema::edit()` branch until the bundle requires DBAL ^4.5.

### Configuration

Defined in `DependencyInjection/Configuration.php`, mapped to container parameters in `SetonoClientExtension`:

```yaml
setono_client:
    cookie:
        name: setono_client_id   # changing this makes existing clients appear new
        expiration: '+365 days'  # any strtotime-parsable string
```

## Conventions

- Strict types everywhere (`declare(strict_types=1)`); concrete classes are `final`.
- State that a service holds per request goes in a `WeakMap` keyed by the request object (see `CachedClientContext`). A fact about the request that another service reads goes in a request attribute instead, as Symfony does with `_route`: that's how `StoreClientSubscriber` learns the new client ids (`ClientContextInterface::NEW_CLIENT_IDS_ATTRIBUTE`) from any client context. It couldn't inject `CookieBasedClientContext` to ask, because an app may decorate that id (ADR-0004), and the decorator would be injected instead.
- New services go in `config/services.xml`. A service's id is its class name (`docs/adr/0004-services-use-their-class-name-as-id.md`), so its definition needs no `class` attribute. A service behind a public interface also gets an interface alias for autowiring, which points straight at the implementation. There are no `.default` aliases. A decorator refers to the service it decorates as `.inner`. To change a service's behavior, decorate its interface rather than editing existing classes, and pick a `decoration-priority` only where the order among decorators matters (`CachedClientContext`). To change the current client, decorate `ClientContextInterface`; `CachedClientContext` stays outermost on its own.
- Tests use `matthiasnoback/symfony-dependency-injection-test` (e.g. `AbstractExtensionTestCase`), `matthiasnoback/symfony-config-test` (`ConfigurationTestCaseTrait`) and Prophecy (`ProphecyTrait`), with the `@test` annotation and snake_case method-name style. Keep the suite at 100% MSI — when adding logic, add a test that kills the corresponding mutant.

## Agent skills

- When grilling (`/mattpocock-skills:grilling`, `/mattpocock-skills:grill-me`, `/mattpocock-skills:grill-with-docs`, and grilling inside other skills), ask via the `AskUserQuestion` tool instead of as plain chat text. The skills ask in chat on purpose and leave this to the project's CLAUDE.md ([mattpocock/skills: native question tool](https://github.com/mattpocock/skills/blob/main/.out-of-scope/native-question-tool.md)).

### Issue tracker

Issues live in GitHub Issues for `Setono/client-bundle`, managed with the `gh` CLI. See `docs/agents/issue-tracker.md`.

### Triage labels

The five default labels: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, `wontfix`. Each label is named after its role. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and one `docs/adr/` at the repo root. See `docs/agents/domain.md`.
