<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional\App\Controller;

use Doctrine\DBAL\Connection;
use Setono\Client\Client;
use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Tests\Functional\App\Doctrine\ConcurrentRequestConnection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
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

    public function setMetadata(
        Client $client,
        #[MapQueryParameter]
        string $key,
        #[MapQueryParameter]
        string $value,
        #[MapQueryParameter]
        ?int $ttl = null,
    ): Response {
        $client->metadata->set($key, $value, $ttl);

        return new Response($client->id);
    }

    public function setMetadataAndFail(Client $client, #[MapQueryParameter] string $key, #[MapQueryParameter] string $value): never
    {
        $client->metadata->set($key, $value);

        throw new \RuntimeException('The request failed after setting the metadata');
    }

    public function removeMetadata(Client $client, #[MapQueryParameter] string $key): Response
    {
        $client->metadata->remove($key);

        return new Response();
    }

    /**
     * Sets the metadata like setMetadata() does, but simulates a concurrent request from the same client
     * that inserts the client's row right before this request does
     */
    public function setMetadataConcurrently(
        Client $client,
        Connection $connection,
        #[MapQueryParameter]
        string $key,
        #[MapQueryParameter]
        string $value,
    ): Response {
        $client->metadata->set($key, $value);

        Assert::isInstanceOf($connection, ConcurrentRequestConnection::class);
        $connection->insertConcurrentlyAfterNextUpdate($client->id);

        return new Response();
    }
}
