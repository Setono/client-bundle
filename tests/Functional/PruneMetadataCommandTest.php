<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

use Setono\ClientBundle\Command\PruneMetadataCommand;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\MetadataStore\DoctrineDbalBasedMetadataStore;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A client with a valid client cookie had its row refreshed within the cookie's lifetime plus a month, so the command
 * deletes only the rows that no client cookie can reach anymore
 */
final class PruneMetadataCommandTest extends FunctionalTestCase
{
    private const DAY = 86_400;

    /**
     * The test application keeps the default expiration of the client cookie, +365 days
     *
     * @test
     */
    public function it_deletes_the_rows_last_updated_before_the_lifetime_of_the_client_cookie_plus_31_days(): void
    {
        $cutoff = time() - (365 + 31) * self::DAY;
        self::insertMetadata('unreachable-client-id', ['foo' => 'bar'], $cutoff - self::DAY);
        self::insertMetadata('long-ago-client-id', ['foo' => 'bar'], 1_000_000_000);
        self::insertMetadata('older-than-the-lifetime-client-id', ['foo' => 'bar'], $cutoff + self::DAY);
        self::insertMetadata('recent-client-id', ['foo' => 'bar'], time());

        $commandTester = new CommandTester((new Application($this->browser->getKernel()))->find('setono:client:prune-metadata'));
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        self::assertStringContainsString('Deleted 2 metadata rows', $commandTester->getDisplay());
        self::assertNull(self::fetchStoredMetadata('unreachable-client-id'));
        self::assertNull(self::fetchStoredMetadata('long-ago-client-id'));
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('older-than-the-lifetime-client-id'));
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('recent-client-id'));
    }

    /**
     * @test
     */
    public function it_follows_the_expiration_of_the_client_cookie(): void
    {
        $cutoff = time() - (30 + 31) * self::DAY;
        self::insertMetadata('unreachable-client-id', ['foo' => 'bar'], $cutoff - self::DAY);
        self::insertMetadata('older-than-the-lifetime-client-id', ['foo' => 'bar'], $cutoff + self::DAY);

        $metadataStore = self::getContainer()->get(DoctrineDbalBasedMetadataStore::class);
        self::assertInstanceOf(DoctrineDbalBasedMetadataStore::class, $metadataStore);

        $commandTester = new CommandTester(new PruneMetadataCommand($metadataStore, new ClientCookieJar('setono_client_id', '+30 days')));
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        self::assertStringContainsString('Deleted 1 metadata rows', $commandTester->getDisplay());
        self::assertNull(self::fetchStoredMetadata('unreachable-client-id'));
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('older-than-the-lifetime-client-id'));
    }
}
