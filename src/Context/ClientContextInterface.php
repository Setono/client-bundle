<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Context;

use Setono\Client\Client;

interface ClientContextInterface
{
    /**
     * The attribute of the main request that lists the client ids of its new clients: client ids that a client context
     * made up for the request, e.g. randomly, so no later request could recognize the client without its client cookie.
     * The bundle stores the metadata of a new client only when its client cookie is stored, and never touches a new
     * client (see MetadataStoreInterface::touch()), because it has no stored metadata yet. A client context that makes
     * up such a client id should add it with AbstractClientContext::newClient(), the attribute's only writer: the bundle
     * reads the attribute as a list and fails the request on any other value
     */
    public const NEW_CLIENT_IDS_ATTRIBUTE = '_setono_client_new_client_ids';

    public function getClient(): Client;
}
