<?php

declare(strict_types=1);

namespace Setono\ClientBundle\EventSubscriber;

use Psr\EventDispatcher\EventDispatcherInterface;
use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Context\CookieBasedClientContext;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\Event\PreStoreCookieEvent;
use Setono\ClientBundle\MetadataStore\MetadataStoreInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Stores the current client with the response, like Symfony's session listener stores the session: its client cookie,
 * unless a listener of PreStoreCookieEvent vetoes it, and then its metadata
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
            // Late, like Symfony's session listener, so the kernel.response listeners before it can still change the metadata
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

        if ($preStoreCookieEvent->store) {
            $this->cookieJar->write($request, $response, $client);
        } elseif (in_array($client->id, $request->attributes->all(CookieBasedClientContext::NEW_CLIENT_IDS_ATTRIBUTE), true)) {
            // No later request could recognize a new client without its client cookie
            return;
        }

        $this->metadataStore->store($client);
    }
}
