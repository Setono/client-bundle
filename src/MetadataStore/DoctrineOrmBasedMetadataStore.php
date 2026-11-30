<?php

declare(strict_types=1);

namespace Setono\ClientBundle\MetadataStore;

use Doctrine\Common\EventManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Setono\Client\Client;
use Setono\Client\Metadata;
use Setono\ClientBundle\Entity\MetadataInterface as MetadataEntityInterface;
use Setono\Doctrine\ORMTrait;

/**
 * Stores the metadata of each client in a row of the configured metadata entity. A client without a row has empty metadata
 */
final class DoctrineOrmBasedMetadataStore implements MetadataStoreInterface
{
    use ORMTrait;

    public function __construct(
        ManagerRegistry $managerRegistry,

        /** @var class-string<MetadataEntityInterface> $metadataEntityClass */
        private readonly string $metadataEntityClass,
    ) {
        $this->managerRegistry = $managerRegistry;
    }

    public function load(string $clientId): Metadata
    {
        return Metadata::lazy(function () use ($clientId): array {
            $entity = $this->getManager($this->metadataEntityClass)->find($this->metadataEntityClass, $clientId);

            return $entity?->getMetadata() ?? [];
        });
    }

    public function store(Client $client): void
    {
        $metadata = $client->metadata;

        if (!$metadata->hasChanged()) {
            return;
        }

        $manager = $this->createWriteManager();

        $entity = $manager->find($this->metadataEntityClass, $client->id);
        if (null === $entity) {
            $entity = new $this->metadataEntityClass();
            $entity->setClientId($client->id);

            $manager->persist($entity);
        }

        $entity->setMetadata($metadata->toArray());

        try {
            $manager->flush();
        } catch (UniqueConstraintViolationException) {
        }
    }

    private function createWriteManager(): EntityManagerInterface
    {
        $manager = $this->getManager($this->metadataEntityClass);

        /** @var EventManager $eventManager ORM 3.7 declares the interface, but still returns the only type its constructor takes */
        $eventManager = $manager->getEventManager();

        return new EntityManager($manager->getConnection(), $manager->getConfiguration(), $eventManager);
    }
}
