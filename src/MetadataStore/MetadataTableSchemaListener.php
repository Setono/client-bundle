<?php

declare(strict_types=1);

namespace Setono\ClientBundle\MetadataStore;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Adds the metadata store's table to the schema that Doctrine generates, so doctrine:migrations:diff and
 * doctrine:schema:update create it
 */
final class MetadataTableSchemaListener
{
    public function __construct(private readonly DoctrineDbalBasedMetadataStore $metadataStore)
    {
    }

    public function postGenerateSchema(GenerateSchemaEventArgs $event): void
    {
        $this->metadataStore->configureSchema($event->getSchema(), $event->getEntityManager()->getConnection());
    }
}
