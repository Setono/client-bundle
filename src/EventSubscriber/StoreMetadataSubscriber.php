<?php

declare(strict_types=1);

namespace Setono\ClientBundle\EventSubscriber;

use Setono\ClientBundle\Context\ClientContextInterface;
use Setono\ClientBundle\Context\CookieBasedClientContext;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\MetadataStore\MetadataStoreInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Stores the metadata of the current client at the end of every main request, unless the current client is a new client
 * whose client cookie wasn't stored, because no later request could recognize it
 */
final class StoreMetadataSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ClientContextInterface $clientContext,
        private readonly ClientCookieJar $cookieJar,
        private readonly MetadataStoreInterface $metadataStore,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::FINISH_REQUEST => 'store',
        ];
    }

    public function store(FinishRequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $client = $this->clientContext->getClient();

        if (CookieBasedClientContext::isNewClient($request, $client->id) && !$this->cookieJar->hasWritten($request)) {
            return;
        }

        $this->metadataStore->store($client);
    }
}
