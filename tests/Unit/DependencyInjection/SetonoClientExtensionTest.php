<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Unit\DependencyInjection;

use Matthias\SymfonyDependencyInjectionTest\PhpUnit\AbstractExtensionTestCase;
use Setono\ClientBundle\Context\CachedClientContext;
use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Context\CookieBasedClientContext;
use Setono\ClientBundle\Controller\ClientValueResolver;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\DependencyInjection\SetonoClientExtension;
use Setono\ClientBundle\EventSubscriber\StoreCookieSubscriber;
use Setono\ClientBundle\EventSubscriber\StoreMetadataSubscriber;
use Setono\ClientBundle\MetadataStore\DoctrineDbalBasedMetadataStore;
use Setono\ClientBundle\MetadataStore\MetadataStoreInterface;
use Setono\ClientBundle\MetadataStore\MetadataTableSchemaListener;

final class SetonoClientExtensionTest extends AbstractExtensionTestCase
{
    protected function getContainerExtensions(): array
    {
        return [
            new SetonoClientExtension(),
        ];
    }

    /**
     * @test
     */
    public function after_loading_the_correct_parameter_has_been_set(): void
    {
        $this->load();

        $this->assertContainerBuilderHasParameter('setono_client.cookie.name', 'setono_client_id');
        $this->assertContainerBuilderHasParameter('setono_client.cookie.expiration', '+365 days');
    }

    /**
     * @test
     */
    public function after_loading_with_custom_values_the_parameters_reflect_them(): void
    {
        $this->load([
            'cookie' => [
                'name' => 'client_id',
                'expiration' => '+30 days',
            ],
        ]);

        $this->assertContainerBuilderHasParameter('setono_client.cookie.name', 'client_id');
        $this->assertContainerBuilderHasParameter('setono_client.cookie.expiration', '+30 days');
    }

    /**
     * @test
     */
    public function after_loading_the_services_are_registered(): void
    {
        $this->load();

        $this->assertContainerBuilderHasService(CookieBasedClientContext::class);
        $this->assertContainerBuilderHasAlias(ClientContextInterface::class, CookieBasedClientContext::class);
        $this->assertContainerBuilderHasService(ClientCookieJar::class);
        $this->assertContainerBuilderHasService(DoctrineDbalBasedMetadataStore::class);
        $this->assertContainerBuilderHasAlias(MetadataStoreInterface::class, DoctrineDbalBasedMetadataStore::class);
    }

    /**
     * @test
     */
    public function after_loading_the_cached_client_context_wraps_every_other_client_context(): void
    {
        $this->load();

        $this->assertContainerBuilderServiceDecoration(CachedClientContext::class, ClientContextInterface::class, null, -1024);
    }

    /**
     * @test
     */
    public function after_loading_the_services_hooking_into_symfony_and_doctrine_are_tagged(): void
    {
        $this->load();

        $this->assertContainerBuilderHasServiceDefinitionWithTag(StoreCookieSubscriber::class, 'kernel.event_subscriber');
        $this->assertContainerBuilderHasServiceDefinitionWithTag(StoreMetadataSubscriber::class, 'kernel.event_subscriber');
        $this->assertContainerBuilderHasServiceDefinitionWithTag(CachedClientContext::class, 'kernel.event_subscriber');
        $this->assertContainerBuilderHasServiceDefinitionWithTag(ClientValueResolver::class, 'controller.argument_value_resolver');
        $this->assertContainerBuilderHasServiceDefinitionWithTag(MetadataTableSchemaListener::class, 'doctrine.event_listener', ['event' => 'postGenerateSchema']);
    }
}
