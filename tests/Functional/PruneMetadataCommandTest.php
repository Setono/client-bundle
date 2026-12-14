<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

use Setono\ClientBundle\Command\PruneMetadataCommand;
use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\MetadataStore\DoctrineDbalBasedMetadataStore;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class PruneMetadataCommandTest extends FunctionalTestCase
{
    private const DAY = 86_400;

    /**
     * Less than a day, so the tests tell 31 days from 32, and more than daylight saving time shifts a lifetime in days
     */
    private const MARGIN = 43_200;

    /**
     * The test application keeps the default expiration of the client cookie, +365 days
     *
     * @test
     */
    public function it_deletes_the_rows_last_updated_before_the_lifetime_of_the_client_cookie_plus_32_days(): void
    {
        $cutoff = time() - (365 + 32) * self::DAY;
        self::insertMetadata('unreachable-client-id', ['foo' => 'bar'], $cutoff - self::MARGIN);
        self::insertMetadata('long-ago-client-id', ['foo' => 'bar'], 1_000_000_000);
        self::insertMetadata('older-than-the-lifetime-client-id', ['foo' => 'bar'], $cutoff + self::MARGIN);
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
        $cutoff = time() - (30 + 32) * self::DAY;
        self::insertMetadata('unreachable-client-id', ['foo' => 'bar'], $cutoff - self::MARGIN);
        self::insertMetadata('older-than-the-lifetime-client-id', ['foo' => 'bar'], $cutoff + self::MARGIN);

        $commandTester = new CommandTester(new PruneMetadataCommand(self::getMetadataStore(), new ClientCookieJar('setono_client_id', '+30 days')));
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        self::assertStringContainsString('Deleted 1 metadata rows', $commandTester->getDisplay());
        self::assertNull(self::fetchStoredMetadata('unreachable-client-id'));
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('older-than-the-lifetime-client-id'));
    }

    /**
     * The store writes the timestamps in UTC
     *
     * @test
     */
    public function it_prunes_before_a_time_in_any_time_zone(): void
    {
        $cutoff = time();
        self::insertMetadata('unreachable-client-id', ['foo' => 'bar'], $cutoff - 3_600);
        self::insertMetadata('recent-client-id', ['foo' => 'bar'], $cutoff + 3_600);

        $deleted = self::getMetadataStore()->prune((new \DateTimeImmutable(sprintf('@%d', $cutoff)))->setTimezone(new \DateTimeZone('America/New_York')));

        self::assertSame(1, (int) $deleted);
        self::assertNull(self::fetchStoredMetadata('unreachable-client-id'));
        self::assertSame(['foo' => 'bar'], self::fetchStoredMetadata('recent-client-id'));
    }

    private static function getMetadataStore(): DoctrineDbalBasedMetadataStore
    {
        $metadataStore = self::getContainer()->get(DoctrineDbalBasedMetadataStore::class);
        self::assertInstanceOf(DoctrineDbalBasedMetadataStore::class, $metadataStore);

        return $metadataStore;
    }
}
