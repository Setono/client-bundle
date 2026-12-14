<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Command;

use Setono\ClientBundle\Cookie\ClientCookieJar;
use Setono\ClientBundle\MetadataStore\DoctrineDbalBasedMetadataStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A client with a valid client cookie was last seen within the cookie's lifetime, and its row was updated within 31 days
 * before that, because the bundle touches it on its first request of each calendar month. A row that wasn't updated within
 * the lifetime plus 32 days belongs to no client cookie. The extra day covers a lifetime that daylight saving time or a
 * leap year makes shorter when the command runs than when the cookie was written
 */
#[AsCommand(name: 'setono:client:prune-metadata', description: 'Deletes the metadata rows that no client cookie can reach anymore')]
final class PruneMetadataCommand extends Command
{
    public function __construct(
        private readonly DoctrineDbalBasedMetadataStore $metadataStore,
        private readonly ClientCookieJar $cookieJar,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // In UTC, so daylight saving time can't shorten the 32 days
        $updatedBefore = (new \DateTimeImmutable(sprintf('@%d', time() - $this->cookieJar->getLifetime())))->sub(new \DateInterval('P32D'));

        $output->writeln(sprintf('Deleted %d metadata rows that no client cookie can reach anymore', $this->metadataStore->prune($updatedBefore)));

        return Command::SUCCESS;
    }
}
