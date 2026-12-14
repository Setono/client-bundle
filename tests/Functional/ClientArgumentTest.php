<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

/**
 * The test application enables DoctrineBundle's EntityValueResolver, as DoctrineBundle does by default. It can start
 * every entity manager to find out whether a controller argument's class is an entity
 */
final class ClientArgumentTest extends FunctionalTestCase
{
    /**
     * The action of /metadata takes a Client argument and nothing else
     *
     * @test
     */
    public function it_starts_no_entity_manager_to_resolve_a_client_argument(): void
    {
        $this->browser->request('GET', '/metadata');

        self::assertResponseIsSuccessful();
        self::assertFalse(self::hasStartedAnEntityManager());
    }
}
