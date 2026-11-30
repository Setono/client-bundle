<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Context;

use Setono\Client\Client;
use Symfony\Component\HttpFoundation\Request;

/**
 * A base for client contexts that make up client ids. newClient() makes a client a new client of the main request, so
 * the bundle stores its metadata only when its client cookie is stored, because no later request could recognize it otherwise
 */
abstract class AbstractClientContext implements ClientContextInterface
{
    final protected function newClient(Request $mainRequest, Client $client = new Client()): Client
    {
        $mainRequest->attributes->set(self::NEW_CLIENT_IDS_ATTRIBUTE, [...$mainRequest->attributes->all(self::NEW_CLIENT_IDS_ATTRIBUTE), $client->id]);

        return $client;
    }
}
