<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Context;

use Setono\Client\Client;

interface ClientContextInterface
{
    /**
     * The attribute of the main request that lists the client ids of its new clients. A client context that makes up a
     * client id for the main request should add it to the list, with AbstractClientContext::newClient(). The bundle then
     * doesn't store that client's metadata when the client cookie isn't stored, because no later request could recognize
     * the client
     */
    public const NEW_CLIENT_IDS_ATTRIBUTE = '_setono_client_new_client_ids';

    public function getClient(): Client;
}
