<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional\App\Context;

use Setono\Client\Client;
use Setono\ClientBundle\Context\AbstractClientContext;
use Setono\ClientBundle\Context\ClientContextInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Like an application that makes up client ids of its own, it gives a request with the "made_up_client" query parameter
 * a new client with a prefixed client id
 */
#[AsDecorator(ClientContextInterface::class)]
final class MadeUpClientContext extends AbstractClientContext
{
    public function __construct(
        #[AutowireDecorated]
        private readonly ClientContextInterface $decorated,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getClient(): Client
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request || !$request->query->has('made_up_client')) {
            return $this->decorated->getClient();
        }

        return $this->newClient($request, new Client(uniqid('made-up-', true)));
    }
}
