<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

/**
 * A client's row records when it was created and when it was last updated, so the prune command can tell the rows
 * that no client cookie can reach anymore
 */
final class MetadataTimestampsTest extends FunctionalTestCase
{
    /**
     * @test
     */
    public function it_gives_a_new_row_the_time_of_the_request_in_utc(): void
    {
        $defaultTimezone = date_default_timezone_get();
        date_default_timezone_set('America/New_York');

        try {
            $before = time();
            $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
            $after = time();
        } finally {
            date_default_timezone_set($defaultTimezone);
        }

        $timestamps = self::fetchTimestamps($this->getClientId());
        self::assertSame($timestamps['created_at'], $timestamps['updated_at']);
        self::assertGreaterThanOrEqual($before, $timestamps['created_at']);
        self::assertLessThanOrEqual($after, $timestamps['created_at']);
    }

    /**
     * @test
     */
    public function it_sets_updated_at_when_the_metadata_changes(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $clientId = $this->getClientId();
        self::storeTimestamps($clientId, createdAt: 1_000_000_000, updatedAt: 1_000_000_000);

        $before = time();
        $this->browser->request('GET', '/metadata/set?key=foo&value=changed');

        $timestamps = self::fetchTimestamps($clientId);
        self::assertSame(1_000_000_000, $timestamps['created_at']);
        self::assertGreaterThanOrEqual($before, $timestamps['updated_at']);
        self::assertSame(['foo' => 'changed'], self::fetchStoredMetadata($clientId));
    }

    /**
     * @test
     *
     * @dataProvider provideLastSeenAtInAnEarlierMonth
     */
    public function it_touches_a_returning_client_on_its_first_request_of_a_month(int $lastSeenAt): void
    {
        self::insertMetadata('other-client-id', ['foo' => 'bar'], 1_000_000_000);
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $clientId = $this->getClientId();
        self::storeTimestamps($clientId, createdAt: 1_000_000_000, updatedAt: 1_000_000_000);
        $this->setClientCookie($clientId, $lastSeenAt);

        $before = time();
        $this->browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame([], preg_grep('/^\s*SELECT\b/i', self::getExecutedQueries()), 'The request loads the metadata');

        $timestamps = self::fetchTimestamps($clientId);
        self::assertSame(1_000_000_000, $timestamps['created_at']);
        self::assertGreaterThanOrEqual($before, $timestamps['updated_at']);
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata($clientId));
        self::assertSame(1_000_000_000, self::fetchTimestamps('other-client-id')['updated_at']);
    }

    /**
     * @test
     */
    public function it_does_not_query_the_database_on_a_later_request_in_the_same_month(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $clientId = $this->getClientId();
        $this->setClientCookie($clientId, time());

        $this->browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame([], self::getExecutedQueries());
    }

    /**
     * @test
     */
    public function it_does_not_touch_a_client_whose_client_cookie_is_vetoed(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $clientId = $this->getClientId();
        self::storeTimestamps($clientId, createdAt: 1_000_000_000, updatedAt: 1_000_000_000);
        $this->setClientCookie($clientId, self::inAnEarlierMonth());

        $this->browser->request('GET', '/?skip_cookie=1');

        self::assertResponseNotHasCookie(self::COOKIE_NAME);
        self::assertSame([], self::getExecutedQueries());
        self::assertSame(1_000_000_000, self::fetchTimestamps($clientId)['updated_at']);
    }

    /**
     * @test
     */
    public function it_writes_the_row_once_when_the_metadata_of_the_first_request_of_a_month_changes(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $clientId = $this->getClientId();
        self::storeTimestamps($clientId, createdAt: 1_000_000_000, updatedAt: 1_000_000_000);
        $this->setClientCookie($clientId, self::inAnEarlierMonth());

        $before = time();
        $this->browser->request('GET', '/metadata/set?key=foo&value=changed');

        $writes = preg_grep('/^\s*(INSERT|UPDATE|DELETE)\b/i', self::getExecutedQueries());
        self::assertIsArray($writes);
        self::assertCount(1, $writes);
        self::assertGreaterThanOrEqual($before, self::fetchTimestamps($clientId)['updated_at']);
        self::assertSame(['foo' => 'changed'], self::fetchStoredMetadata($clientId));
    }

    /**
     * @test
     */
    public function it_does_not_create_a_row_when_it_touches_a_returning_client_without_one(): void
    {
        $this->setClientCookie('client-without-row', self::inAnEarlierMonth());

        $this->browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(0, self::countStoredMetadata());
    }

    /**
     * The test application's QueryParameterClientContext makes the client that the "client_id" query parameter names the
     * current client. The client cookie still holds the client id of the cookie
     *
     * @test
     */
    public function it_touches_the_current_client_when_a_decorator_of_the_client_context_switches_it(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&client_id=decorated-client-id');
        self::storeTimestamps('decorated-client-id', createdAt: 1_000_000_000, updatedAt: 1_000_000_000);
        $this->setClientCookie('cookie-client-id', time());

        $before = time();
        $this->browser->request('GET', '/?client_id=decorated-client-id');

        self::assertSame('decorated-client-id', $this->getClientId());
        self::assertGreaterThanOrEqual($before, self::fetchTimestamps('decorated-client-id')['updated_at']);
    }

    /**
     * 32 days before now is in an earlier calendar month, whatever the day
     */
    /**
     * @return iterable<string, array{int}>
     */
    public static function provideLastSeenAtInAnEarlierMonth(): iterable
    {
        yield '32 days ago' => [time() - 32 * 86_400];
        yield '62 days ago' => [time() - 62 * 86_400];
        yield 'the same calendar month a year ago' => [(new \DateTimeImmutable('first day of this month 12:00 -1 year', new \DateTimeZone('UTC')))->getTimestamp()];
    }

    private static function inAnEarlierMonth(): int
    {
        return time() - 32 * 86_400;
    }
}
