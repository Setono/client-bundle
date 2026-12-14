<?php

declare(strict_types=1);

namespace Setono\ClientBundle\EventSubscriber;

use Psr\EventDispatcher\EventDispatcherInterface;
use Setono\Client\Client;
use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\Event\PreStoreCookieEvent;
use Setono\ClientBundle\MetadataStore\MetadataStoreInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Stores the current client with the response, like Symfony's session listener stores the session: its client cookie,
 * unless a listener of PreStoreCookieEvent vetoes it, and then its metadata. Once a calendar month it touches a returning
 * client whose metadata didn't change, so its stored metadata isn't pruned
 */
final class StoreClientSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ClientContextInterface $clientContext,
        private readonly ClientCookieJar $cookieJar,
        private readonly MetadataStoreInterface $metadataStore,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Late, so the kernel.response listeners before it can still change the metadata
            KernelEvents::RESPONSE => ['store', -1000],
        ];
    }

    public function store(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();
        $client = $this->clientContext->getClient();

        $preStoreCookieEvent = new PreStoreCookieEvent($request, $response);
        $this->eventDispatcher->dispatch($preStoreCookieEvent);

        $isNewClient = in_array($client->id, $request->attributes->all(ClientContextInterface::NEW_CLIENT_IDS_ATTRIBUTE), true);

        if ($preStoreCookieEvent->store) {
            $this->cookieJar->write($request, $response, $client);

            // A new client has no row yet, which skips every request from a bot that keeps no cookies. Storing changed
            // metadata refreshes the row anyway, so a request writes it at most once
            if (!$isNewClient && !$client->metadata->hasChanged() && !$this->wasSeenThisMonth($request, $client)) {
                $this->metadataStore->touch($client->id);
            }
        } elseif ($isNewClient) {
            return;
        }

        $this->metadataStore->store($client);
    }

    /**
     * Tells whether the request's client cookie holds the client's id with a last seen timestamp in the current calendar
     * month (UTC). Calendar months, so a client that visits every day is still touched once a month
     */
    private function wasSeenThisMonth(Request $request, Client $client): bool
    {
        $cookie = $this->cookieJar->read($request);

        return $cookie?->clientId === $client->id && gmdate('Ym', $cookie->lastSeenAt) === gmdate('Ym');
    }
}
