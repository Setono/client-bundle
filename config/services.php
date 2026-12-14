<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Setono\ClientBundle\Command\PruneMetadataCommand;
use Setono\ClientBundle\Context\CachedClientContext;
use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Context\CookieBasedClientContext;
use Setono\ClientBundle\Controller\ClientValueResolver;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\EventSubscriber\StoreClientSubscriber;
use Setono\ClientBundle\MetadataStore\DoctrineDbalBasedMetadataStore;
use Setono\ClientBundle\MetadataStore\MetadataStoreInterface;
use Setono\ClientBundle\MetadataStore\MetadataTableSchemaListener;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->alias(ClientContextInterface::class, CookieBasedClientContext::class);

    $services->set(CookieBasedClientContext::class)
        ->args([
            service('request_stack'),
            service(ClientCookieJar::class),
            service(MetadataStoreInterface::class),
        ])
    ;

    // The negative priority puts it outside the application's decorators of the interface, so a request gets one client
    // even from a decorator that creates a client on every call. Inject the interface: injecting CookieBasedClientContext skips the cache
    $services->set(CachedClientContext::class)
        ->decorate(ClientContextInterface::class, priority: -1024)
        ->args([
            service('.inner'),
            service('request_stack'),
        ])
        // Keeps the request for the listeners of kernel.terminate
        ->tag('kernel.event_subscriber')
    ;

    $services->set(ClientCookieJar::class)
        ->args([
            param('setono_client.cookie.name'),
            param('setono_client.cookie.expiration'),
        ])
    ;

    $services->set(PruneMetadataCommand::class)
        ->args([
            service(DoctrineDbalBasedMetadataStore::class),
            service(ClientCookieJar::class),
        ])
        ->tag('console.command')
    ;

    $services->set(ClientValueResolver::class)
        ->args([
            service(ClientContextInterface::class),
        ])
        // Above DoctrineBundle's EntityValueResolver (110), which can start every entity manager to learn that Client isn't an entity.
        // Symfony's RequestValueResolver, SessionValueResolver and UserValueResolver run before it at 120 too
        ->tag('controller.argument_value_resolver', ['priority' => 120])
    ;

    $services->set(StoreClientSubscriber::class)
        ->args([
            service(ClientContextInterface::class),
            service(ClientCookieJar::class),
            service(MetadataStoreInterface::class),
            service('event_dispatcher'),
        ])
        ->tag('kernel.event_subscriber')
    ;

    // Inject the interface, so a decorator of the interface handles loading, storing and touching
    $services->alias(MetadataStoreInterface::class, DoctrineDbalBasedMetadataStore::class);

    $services->set(DoctrineDbalBasedMetadataStore::class)
        ->args([
            service_closure('database_connection'),
        ])
    ;

    $services->set(MetadataTableSchemaListener::class)
        ->args([
            service(DoctrineDbalBasedMetadataStore::class),
        ])
        ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema'])
    ;
};
