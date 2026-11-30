<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

use Doctrine\DBAL\Connection;
use Setono\Client\Cookie;
use Setono\ClientBundle\Tests\Functional\App\Kernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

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

    protected static function getConnection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
