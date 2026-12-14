<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Setono\Client\Cookie;
use Setono\ClientBundle\Tests\Functional\App\Kernel;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;

/**
 * Boots the test application. tests/bootstrap.php creates the schema once, and DAMA DoctrineTestBundle rolls back
 * what each test writes. Like PHP-FPM, every request is handled by a new container
 */
abstract class FunctionalTestCase extends WebTestCase
{
    protected const COOKIE_NAME = 'setono_client_id';

    protected KernelBrowser $browser;

    protected function setUp(): void
    {
        // Fixed, so APP_ENV and APP_DEBUG in the environment, e.g. from the Symfony CLI, don't change the application
        $this->browser = static::createClient(['environment' => 'test', 'debug' => true]);

        // An exception fails the test instead of becoming an error response
        $this->browser->catchExceptions(false);
    }

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    /**
     * Returns the cookie stored in the browser
     */
    protected function getCookie(): Cookie
    {
        $cookie = $this->browser->getCookieJar()->get(self::COOKIE_NAME);
        self::assertNotNull($cookie, 'The browser does not have the client id cookie');

        return Cookie::fromString($cookie->getValue());
    }

    protected function setClientCookie(string $clientId, int $lastSeenAt): void
    {
        $this->browser->getCookieJar()->set(new BrowserCookie(self::COOKIE_NAME, (new Cookie($clientId, 2, 1_000_000_000, $lastSeenAt))->toString(), null, '/', 'localhost'));
    }

    /**
     * Returns the client id stored in the browser's cookie
     */
    protected function getClientId(): string
    {
        return $this->getCookie()->clientId;
    }

    /**
     * Returns the metadata stored in the database for the given client, or null if the client has no row
     *
     * @return array<array-key, mixed>|null
     */
    protected static function fetchStoredMetadata(string $clientId): ?array
    {
        $metadata = self::getConnection()->fetchOne('SELECT metadata FROM setono_client__metadata WHERE client_id = ?', [$clientId]);

        if (false === $metadata) {
            return null;
        }

        if (null === $metadata) {
            return [];
        }

        self::assertIsString($metadata);
        $metadata = json_decode($metadata, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($metadata);

        return $metadata;
    }

    /**
     * Returns the created_at and updated_at of the given client's row as Unix timestamps. The store writes them in UTC
     *
     * @return array{created_at: int, updated_at: int}
     */
    protected static function fetchTimestamps(string $clientId): array
    {
        $row = self::getConnection()->fetchAssociative('SELECT created_at, updated_at FROM setono_client__metadata WHERE client_id = ?', [$clientId]);
        self::assertIsArray($row, sprintf('The client %s has no row', $clientId));

        $timestamps = [];
        foreach (['created_at', 'updated_at'] as $column) {
            self::assertIsString($row[$column]);
            $timestamps[$column] = (new \DateTimeImmutable($row[$column], new \DateTimeZone('UTC')))->getTimestamp();
        }

        return $timestamps;
    }

    /**
     * Stores a row for the given client that was created and last updated at the given time
     *
     * @param array<string, mixed> $metadata
     */
    protected static function insertMetadata(string $clientId, array $metadata, int $updatedAt): void
    {
        self::getConnection()->insert('setono_client__metadata', [
            'client_id' => $clientId,
            'metadata' => json_encode($metadata, \JSON_THROW_ON_ERROR),
            'created_at' => gmdate('Y-m-d H:i:s', $updatedAt),
            'updated_at' => gmdate('Y-m-d H:i:s', $updatedAt),
        ]);
    }

    protected static function storeTimestamps(string $clientId, int $createdAt, int $updatedAt): void
    {
        self::getConnection()->update('setono_client__metadata', [
            'created_at' => gmdate('Y-m-d H:i:s', $createdAt),
            'updated_at' => gmdate('Y-m-d H:i:s', $updatedAt),
        ], [
            'client_id' => $clientId,
        ]);
    }

    protected static function countStoredMetadata(): int
    {
        $count = self::getConnection()->fetchOne('SELECT COUNT(*) FROM setono_client__metadata');
        self::assertIsNumeric($count);

        return (int) $count;
    }

    /**
     * @param array<string, mixed>|null $metadata
     */
    protected static function storeMetadata(string $clientId, ?array $metadata): void
    {
        self::getConnection()->update('setono_client__metadata', [
            'metadata' => null === $metadata ? null : json_encode($metadata, \JSON_THROW_ON_ERROR),
        ], [
            'client_id' => $clientId,
        ]);
    }

    /**
     * Returns the SQL of the queries that the last request executed, as recorded by DoctrineBundle in debug mode
     *
     * @return list<string>
     */
    protected static function getExecutedQueries(): array
    {
        $debugDataHolder = self::getContainer()->get('test.doctrine.debug_data_holder');
        self::assertInstanceOf(DebugDataHolder::class, $debugDataHolder);

        $queries = [];
        foreach ($debugDataHolder->getData() as $connectionQueries) {
            self::assertIsArray($connectionQueries);

            foreach ($connectionQueries as $query) {
                self::assertIsArray($query);
                self::assertIsString($query['sql']);

                $queries[] = $query['sql'];
            }
        }

        return $queries;
    }

    /**
     * Tells whether the last request started any entity manager
     */
    protected static function hasStartedAnEntityManager(): bool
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

    protected static function getConnection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
