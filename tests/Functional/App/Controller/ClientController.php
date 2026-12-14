<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional\App\Controller;

use Doctrine\DBAL\Connection;
use Setono\Client\Client;
use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Tests\Functional\App\Doctrine\ConcurrentRequestConnection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Webmozart\Assert\Assert;

final class ClientController
{
    public function __construct(
        private readonly ClientContextInterface $clientContext,
    ) {
    }

    /**
     * Doesn't use the client
     */
    public function noClient(): Response
    {
        return new Response();
    }

    /**
     * Uses the client, but not its metadata
     */
    public function id(): Response
    {
        return new Response($this->clientContext->getClient()->id);
    }

    public function showMetadata(Client $client): JsonResponse
    {
        return new JsonResponse(iterator_to_array($client->metadata));
    }

    public function setMetadata(Request $request, Client $client): Response
    {
        $ttl = $request->query->get('ttl');

        $client->metadata->set(
            $request->query->getString('key'),
            $request->query->getString('value'),
            null === $ttl ? null : (int) $ttl,
        );

        return new Response($client->id);
    }

    public function setMetadataAndFail(Request $request, Client $client): never
    {
        $client->metadata->set($request->query->getString('key'), $request->query->getString('value'));

        throw new \RuntimeException('The request failed after setting the metadata');
    }

    public function removeMetadata(Request $request, Client $client): Response
    {
        $client->metadata->remove($request->query->getString('key'));

        return new Response();
    }

    /**
     * Sets the metadata like setMetadata() does, but simulates a concurrent request from the same client
     * that inserts the client's row right before this request does
     */
    public function setMetadataConcurrently(Request $request, Client $client, Connection $connection): Response
    {
        $client->metadata->set($request->query->getString('key'), $request->query->getString('value'));

        Assert::isInstanceOf($connection, ConcurrentRequestConnection::class);
        $connection->insertConcurrentlyAfterNextUpdate($client->id);

        return new Response();
    }
}
