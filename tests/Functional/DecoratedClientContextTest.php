<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

use Setono\Client\Cookie;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;

/**
 * The test application's QueryParameterClientContext decorates the interface, reads the "client_id" query parameter
 * and creates a client on every call. Its MadeUpClientContext makes up client ids of its own
 */
final class DecoratedClientContextTest extends FunctionalTestCase
{
    /**
     * @test
     */
    public function it_lets_a_decorator_of_the_interface_choose_the_current_client(): void
    {
        $this->browser->request('GET', '/?client_id=decorated-client-id');

        self::assertSame('decorated-client-id', $this->browser->getResponse()->getContent());
        self::assertSame('decorated-client-id', $this->getClientId());
    }

    /**
     * @test
     */
    public function it_rewrites_the_client_cookie_with_fresh_timestamps_when_the_current_client_differs(): void
    {
        $this->browser->getCookieJar()->set(new BrowserCookie(self::COOKIE_NAME, (new Cookie('cookie-client-id', 2, 1_000, 2_000))->toString(), null, '/', 'localhost'));

        $before = time();
        $this->browser->request('GET', '/?client_id=decorated-client-id');

        $cookie = $this->getCookie();
        self::assertSame('decorated-client-id', $cookie->clientId);
        self::assertGreaterThanOrEqual($before, $cookie->firstSeenAt);
    }

    /**
     * @test
     */
    public function it_stores_the_metadata_of_the_current_client_of_a_decorator_of_the_interface(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&client_id=decorated-client-id');

        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('decorated-client-id'));
    }

    /**
     * The decorator recognizes the client without the client cookie, so a later request can too
     *
     * @test
     */
    public function it_stores_the_metadata_of_the_current_client_of_a_decorator_of_the_interface_when_the_client_cookie_was_vetoed(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&client_id=decorated-client-id&skip_cookie=1');

        self::assertResponseNotHasCookie(self::COOKIE_NAME);
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('decorated-client-id'));
    }

    /**
     * @test
     */
    public function it_does_not_store_the_metadata_of_a_new_client_that_a_decorator_of_the_interface_made_up_when_the_client_cookie_was_vetoed(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&made_up_client=1&skip_cookie=1');

        self::assertStringStartsWith('made-up-', (string) $this->browser->getResponse()->getContent());
        self::assertResponseNotHasCookie(self::COOKIE_NAME);
        self::assertSame(0, self::countStoredMetadata());
    }

    /**
     * @test
     */
    public function it_refuses_to_store_a_current_client_id_that_is_not_valid(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The client id must be a non-empty UTF-8 string');

        $this->browser->request('GET', '/?client_id=');
    }
}
