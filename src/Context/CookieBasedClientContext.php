<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Context;

use Setono\Client\Client;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\MetadataStore\MetadataStoreInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Recognizes the client by the client cookie of the main request. A request without a valid client cookie gets a new
 * client. Without a request, every call gets an anonymous client. CachedClientContext gives a request one client
 */
final class CookieBasedClientContext implements ClientContextInterface
{
    private const NEW_CLIENT_IDS_ATTRIBUTE = '_setono_client_new_client_ids';

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ClientCookieJar $cookieJar,
        private readonly MetadataStoreInterface $metadataStore,
    ) {
    }

    public function getClient(): Client
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request) {
            return new Client();
        }

        $cookie = $this->cookieJar->read($request);
        if (null === $cookie) {
            $client = new Client();
            $request->attributes->set(self::NEW_CLIENT_IDS_ATTRIBUTE, [...$request->attributes->all(self::NEW_CLIENT_IDS_ATTRIBUTE), $client->id]);

            return $client;
        }

        return new Client($cookie->clientId, $this->metadataStore->load($cookie->clientId));
    }

    /**
     * Tells whether this context gave the given main request a new client with the given client id
     *
     * @internal
     */
    public static function isNewClient(Request $request, string $clientId): bool
    {
        return in_array($clientId, $request->attributes->all(self::NEW_CLIENT_IDS_ATTRIBUTE), true);
    }
}
