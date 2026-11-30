<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Event;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class PreStoreCookieEvent
{
    /**
     * If you don't want to store the cookie, set this to false. When the current client is a new client, the bundle then
     * doesn't store its metadata either, because no later request could recognize it
     */
    public bool $store = true;

    public function __construct(
        public readonly Request $request,
        public readonly Response $response,
    ) {
    }
}
