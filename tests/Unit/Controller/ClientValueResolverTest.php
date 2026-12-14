<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Setono\Client\Client;
use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Controller\ClientValueResolver;
use Setono\ClientBundle\Tests\Unit\Controller\Fixture\AppClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

final class ClientValueResolverTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @test
     */
    public function it_resolves(): void
    {
        $clientContext = $this->prophesize(ClientContextInterface::class);
        $clientContext->getClient()->willReturn(new Client('id'));

        $resolver = new ClientValueResolver($clientContext->reveal());
        $resolved = $resolver->resolve(new Request(), new ArgumentMetadata('foo', Client::class, false, false, null));

        self::assertCount(1, $resolved);
        self::assertSame('id', $resolved[0]->id);
    }

    /**
     * @test
     */
    public function it_resolves_arguments_typed_with_a_subclass_the_current_client_is_an_instance_of(): void
    {
        $client = new AppClient('id');

        $clientContext = $this->prophesize(ClientContextInterface::class);
        $clientContext->getClient()->willReturn($client);

        $resolver = new ClientValueResolver($clientContext->reveal());
        $resolved = $resolver->resolve(new Request(), new ArgumentMetadata('foo', AppClient::class, false, false, null));

        self::assertSame([$client], $resolved);
    }

    /**
     * @test
     */
    public function it_does_not_resolve_arguments_typed_with_a_subclass_the_current_client_is_not_an_instance_of(): void
    {
        $clientContext = $this->prophesize(ClientContextInterface::class);
        $clientContext->getClient()->willReturn(new Client('id'));

        $resolver = new ClientValueResolver($clientContext->reveal());
        $resolved = $resolver->resolve(new Request(), new ArgumentMetadata('foo', AppClient::class, false, false, null));

        self::assertSame([], $resolved);
    }

    /**
     * @test
     */
    public function it_does_not_resolve_arguments_named_like_a_request_attribute(): void
    {
        $clientContext = $this->prophesize(ClientContextInterface::class);
        $clientContext->getClient()->shouldNotBeCalled();

        $resolver = new ClientValueResolver($clientContext->reveal());
        $resolved = $resolver->resolve(new Request(attributes: ['foo' => new Client('attribute')]), new ArgumentMetadata('foo', Client::class, false, false, null));

        self::assertSame([], $resolved);
    }

    /**
     * @test
     */
    public function it_does_not_resolve_arguments_that_are_not_clients(): void
    {
        $clientContext = $this->prophesize(ClientContextInterface::class);
        $clientContext->getClient()->shouldNotBeCalled();

        $resolver = new ClientValueResolver($clientContext->reveal());
        $resolved = $resolver->resolve(new Request(), new ArgumentMetadata('foo', \stdClass::class, false, false, null));

        self::assertSame([], $resolved);
    }
}
