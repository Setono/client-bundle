<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

use Doctrine\Persistence\ManagerRegistry;
use Setono\Client\Metadata;
use Setono\ClientBundle\Tests\Functional\App\Doctrine\ConcurrentRequestConnection;

final class MetadataTest extends FunctionalTestCase
{
    /**
     * @test
     */
    public function it_does_not_store_anything_for_a_visitor_that_does_not_use_metadata(): void
    {
        $this->browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(0, self::countStoredMetadata());
    }

    /**
     * @test
     */
    public function it_stores_the_metadata_of_a_new_visitor(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        self::assertResponseIsSuccessful();
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata($this->getClientId()));
    }

    /**
     * @test
     */
    public function it_does_not_store_the_metadata_of_a_new_visitor_whose_client_cookie_was_vetoed(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&skip_cookie=1');

        self::assertResponseIsSuccessful();
        self::assertResponseNotHasCookie(self::COOKIE_NAME);
        self::assertSame(0, self::countStoredMetadata());
    }

    /**
     * FunctionalTestCase doesn't catch exceptions, so the failed request ends without a response
     *
     * @test
     */
    public function it_does_not_store_metadata_when_the_request_ends_without_a_response(): void
    {
        try {
            $this->browser->request('GET', '/metadata/set-and-fail?key=foo&value=bar');
            self::fail('The request did not fail');
        } catch (\RuntimeException $e) {
            self::assertSame('The request failed after setting the metadata', $e->getMessage());
        }

        self::assertSame(0, self::countStoredMetadata());
    }

    /**
     * @test
     */
    public function it_stores_the_metadata_of_a_returning_visitor_whose_client_cookie_was_vetoed(): void
    {
        $this->browser->request('GET', '/');

        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&skip_cookie=1');

        self::assertResponseIsSuccessful();
        self::assertResponseNotHasCookie(self::COOKIE_NAME);
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata($this->getClientId()));
    }

    /**
     * @test
     */
    public function it_loads_the_stored_metadata_of_a_returning_visitor(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        $this->browser->request('GET', '/metadata');

        self::assertResponseIsSuccessful();
        self::assertSame(['foo' => 'bar'], $this->getResponseData());
    }

    /**
     * @test
     */
    public function it_gives_a_returning_visitor_without_stored_metadata_empty_metadata(): void
    {
        $this->browser->request('GET', '/');

        $this->browser->request('GET', '/metadata');

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->getResponseData());
    }

    /**
     * @test
     */
    public function it_stores_the_metadata_of_a_returning_visitor_without_stored_metadata(): void
    {
        $this->browser->request('GET', '/');

        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        self::assertResponseIsSuccessful();
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata($this->getClientId()));
    }

    /**
     * @test
     */
    public function it_updates_the_stored_metadata_of_a_returning_visitor(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $this->browser->request('GET', '/metadata/set?key=baz&value=qux');
        $this->browser->request('GET', '/metadata/set?key=foo&value=changed');

        // assertEquals() because MySQL doesn't keep the order of the keys in a JSON column
        self::assertEquals(['foo' => 'changed', 'baz' => 'qux'], self::fetchStoredMetadata($this->getClientId()));
        self::assertSame(1, self::countStoredMetadata());
    }

    /**
     * @test
     */
    public function it_removes_metadata(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $this->browser->request('GET', '/metadata/set?key=baz&value=qux');

        $this->browser->request('GET', '/metadata/remove?key=foo');
        self::assertSame(['baz' => 'qux'], self::fetchStoredMetadata($this->getClientId()));
    }

    /**
     * @test
     */
    public function it_deletes_the_row_when_the_last_key_is_removed(): void
    {
        self::insertMetadata('other-client-id', ['foo' => 'bar'], time());
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        $this->browser->request('GET', '/metadata/remove?key=foo');

        self::assertResponseIsSuccessful();
        self::assertNull(self::fetchStoredMetadata($this->getClientId()));
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('other-client-id'));
    }

    /**
     * @test
     */
    public function it_deletes_the_row_when_every_key_expired(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $clientId = $this->getClientId();
        self::storeMetadata($clientId, ['foo' => 'bar', Metadata::EXPIRES_KEY => ['foo' => time() - 1]]);

        $this->browser->request('GET', '/metadata');

        self::assertSame([], $this->getResponseData());
        self::assertNull(self::fetchStoredMetadata($clientId));
    }

    /**
     * @test
     */
    public function it_keeps_the_metadata_of_each_visitor_apart(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=first');
        $firstClientId = $this->getClientId();

        $this->browser->getCookieJar()->clear();
        $this->browser->request('GET', '/metadata/set?key=foo&value=second');
        $secondClientId = $this->getClientId();

        self::assertNotSame($firstClientId, $secondClientId);
        self::assertSame(['foo' => 'first'], self::fetchStoredMetadata($firstClientId));
        self::assertSame(['foo' => 'second'], self::fetchStoredMetadata($secondClientId));
    }

    /**
     * @test
     */
    public function it_does_not_query_the_database_when_the_metadata_is_not_used(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $this->setClientCookie($this->getClientId(), time());

        $this->browser->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSame([], self::getExecutedQueries());

        // Proves that the queries of a request are recorded
        $this->browser->request('GET', '/metadata');
        self::assertNotSame([], self::getExecutedQueries());
    }

    /**
     * @test
     */
    public function it_does_not_query_the_database_for_a_new_visitor_that_does_not_use_metadata(): void
    {
        $this->browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame([], self::getExecutedQueries());
    }

    /**
     * @test
     */
    public function it_does_not_query_the_database_for_a_returning_visitor_without_stored_metadata_that_does_not_use_it(): void
    {
        $this->browser->request('GET', '/');
        $this->setClientCookie($this->getClientId(), time());

        $this->browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame([], self::getExecutedQueries());
        self::assertSame(0, self::countStoredMetadata());
    }

    /**
     * @test
     */
    public function it_does_not_start_the_database_connection_when_the_metadata_is_not_used(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $this->setClientCookie($this->getClientId(), time());

        $this->browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertFalse(self::hasStartedTheDatabaseConnection());

        // Proves that a request that uses the metadata starts the database connection
        $this->browser->request('GET', '/metadata');
        self::assertTrue(self::hasStartedTheDatabaseConnection());
    }

    /**
     * @test
     */
    public function it_does_not_start_the_database_connection_for_a_new_visitor_that_does_not_use_metadata(): void
    {
        $this->browser->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertFalse(self::hasStartedTheDatabaseConnection());
    }

    /**
     * So the bundle can't flush the changes that the application didn't flush, or close the application's entity manager
     *
     * @test
     */
    public function it_stores_metadata_without_an_entity_manager(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        self::assertResponseIsSuccessful();
        self::assertFalse(self::hasStartedAnEntityManager());
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata($this->getClientId()));
    }

    /**
     * Rows that the bundle stored before 2.0 hold null instead of empty metadata
     *
     * @test
     */
    public function it_gives_a_returning_visitor_whose_stored_metadata_is_null_empty_metadata(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        self::storeMetadata($this->getClientId(), null);

        $this->browser->request('GET', '/metadata');

        self::assertResponseIsSuccessful();
        self::assertSame([], $this->getResponseData());
    }

    /**
     * MySQL doesn't keep the order of the keys in a JSON column, so the stored metadata can come back in another order
     * than the metadata stores it in. That isn't a change
     *
     * @test
     */
    public function it_does_not_store_metadata_that_was_set_to_the_value_it_already_has(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        // The reserved expiry key first, as MySQL may return it, where the metadata itself puts it last
        self::storeMetadata($this->getClientId(), [
            Metadata::EXPIRES_KEY => ['baz' => time() + 3600],
            'foo' => 'bar',
            'baz' => 'qux',
        ]);

        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        self::assertResponseIsSuccessful();

        $queries = self::getExecutedQueries();
        self::assertNotSame([], preg_grep('/^\s*SELECT\b/i', $queries), 'The request loads the stored metadata');
        self::assertSame([], preg_grep('/^\s*(INSERT|UPDATE)\b/i', $queries));
    }

    /**
     * Stores the row with its keys in another order first, like it_does_not_store_metadata_that_was_set_to_the_value_it_already_has()
     *
     * @test
     */
    public function it_does_not_store_metadata_that_was_only_read(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        self::storeMetadata($this->getClientId(), [
            Metadata::EXPIRES_KEY => ['foo' => time() + 3600],
            'foo' => 'bar',
        ]);

        $this->browser->request('GET', '/metadata');
        self::assertResponseIsSuccessful();
        self::assertSame(['foo' => 'bar'], $this->getResponseData());

        $queries = self::getExecutedQueries();
        self::assertNotSame([], preg_grep('/^\s*SELECT\b/i', $queries), 'The request loads the stored metadata');
        self::assertSame([], preg_grep('/^\s*(INSERT|UPDATE)\b/i', $queries));
    }

    /**
     * @test
     */
    public function it_removes_the_expiry_when_a_value_is_set_without_a_ttl(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&ttl=3600');
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');

        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata($this->getClientId()));
    }

    /**
     * @test
     */
    public function it_keeps_the_expiry_of_metadata_between_requests(): void
    {
        $before = time();
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar&ttl=3600');

        $stored = self::fetchStoredMetadata($this->getClientId());
        self::assertIsArray($stored);
        self::assertSame('bar', $stored['foo']);

        $expires = $stored[Metadata::EXPIRES_KEY];
        self::assertIsArray($expires);
        self::assertIsInt($expires['foo']);
        self::assertGreaterThanOrEqual($before + 3600, $expires['foo']);
        self::assertLessThanOrEqual(time() + 3600, $expires['foo']);

        $this->browser->request('GET', '/metadata');
        self::assertSame(['foo' => 'bar'], $this->getResponseData());
    }

    /**
     * @test
     */
    public function it_removes_expired_metadata(): void
    {
        $this->browser->request('GET', '/metadata/set?key=foo&value=bar');
        $clientId = $this->getClientId();

        self::storeMetadata($clientId, [
            'foo' => 'bar',
            'baz' => 'qux',
            Metadata::EXPIRES_KEY => ['foo' => time() - 1],
        ]);

        $this->browser->request('GET', '/metadata');

        self::assertSame(['baz' => 'qux'], $this->getResponseData());
        self::assertSame(['baz' => 'qux'], self::fetchStoredMetadata($clientId));
    }

    /**
     * The request that stores last wins, as it does when the row existed before both requests
     *
     * @test
     */
    public function it_overwrites_the_row_that_a_concurrent_request_inserted_first(): void
    {
        self::insertMetadata('other-client-id', ['foo' => 'other'], time());

        $before = time();
        $this->browser->request('GET', '/metadata/set-concurrently?key=foo&value=bar');

        self::assertResponseIsSuccessful();
        self::assertResponseHasCookie(self::COOKIE_NAME);

        $clientId = $this->getClientId();
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata($clientId));

        $timestamps = self::fetchTimestamps($clientId);
        self::assertSame(ConcurrentRequestConnection::INSERTED_AT, $timestamps['created_at']);
        self::assertGreaterThanOrEqual($before, $timestamps['updated_at']);

        self::assertSame(['foo' => 'other'], self::fetchStoredMetadata('other-client-id'));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function getResponseData(): array
    {
        $data = json_decode((string) $this->browser->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * Tells whether the last request started any entity manager
     */
    private static function hasStartedAnEntityManager(): bool
    {
        $managerRegistry = self::getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $managerRegistry);

        foreach ($managerRegistry->getManagerNames() as $serviceId) {
            if (self::getContainer()->initialized($serviceId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether the last request started the connection that the bundle stores the metadata on
     */
    private static function hasStartedTheDatabaseConnection(): bool
    {
        return self::getContainer()->initialized('doctrine.dbal.default_connection');
    }
}
