# Services use their class name as id

In 2.0, every service the bundle defines has its class name as its id, e.g. `Setono\ClientBundle\Context\CookieBasedClientContext`, and each interface aliases its implementation directly. In 1.x, the ids were like `setono_client.client_context.cookie_based`, with a `setono_client.<concern>.default` alias between the interface and the implementation. Code that names a service with `::class` gets a reference that PHPStan and the IDE check and that follows a rename, which a string id doesn't. The interfaces' ids were class names already, so the bundle now has one id scheme.

## Considered Options

- **Prefix every id with the bundle alias**, as Symfony's bundle best practices ask: rejected. The reason they give is that a bundle shouldn't rely on autowiring or autoconfiguration, and the bundle defines every service explicitly whatever its id.
- **Keep the `.default` aliases**: rejected. The interface is the seam: an app decorates it, or overrides its alias to swap the implementation, so `.default` was a second name for it.

## Consequences

An app can autowire the bundle's concrete classes, which used to fail to compile. A type-hint on `CookieBasedClientContext` skips `CachedClientContext`, so a request without a client cookie gets a new client on every call, and one on `DoctrineOrmBasedMetadataStore` skips the app's decorators of `MetadataStoreInterface`. The docs say to inject the interfaces.

An app can also decorate `CookieBasedClientContext`, and `CachedClientContext` still wraps it, because Symfony points a decorator of an alias at the id the alias names. The docs and tests name only the interfaces: a decorator of an implementation stops running when an app overrides the interface's alias to swap the implementation.
