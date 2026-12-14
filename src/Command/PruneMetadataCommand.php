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
 * A client with a valid client cookie was seen within the cookie's lifetime, and the bundle refreshes its row on its
 * first request of each calendar month. So a row that wasn't updated within the lifetime plus 31 days belongs to no
 * client cookie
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
        $updatedBefore = strtotime('-31 days', time() - $this->cookieJar->getLifetime());

        $output->writeln(sprintf('Deleted %s metadata rows that no client cookie can reach anymore', $this->metadataStore->prune($updatedBefore)));

        return Command::SUCCESS;
    }
}
