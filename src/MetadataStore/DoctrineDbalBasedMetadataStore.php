<?php

declare(strict_types=1);

namespace Setono\ClientBundle\MetadataStore;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Setono\Client\Client;
use Setono\Client\Metadata;

/**
 * Stores the metadata of each client in a row of its own table
 */
final class DoctrineDbalBasedMetadataStore implements MetadataStoreInterface
{
    private const TABLE = 'setono_client__metadata';

    /**
     * @param \Closure(): Connection $connection
     */
    public function __construct(private readonly \Closure $connection)
    {
    }

    public function load(string $clientId): Metadata
    {
        return Metadata::lazy(function () use ($clientId): array {
            $connection = ($this->connection)();

            $value = $connection->fetchOne(sprintf('SELECT metadata FROM %s WHERE client_id = ?', self::TABLE), [$clientId]);
            if (false === $value) {
                return [];
            }

            /** @var array<string, mixed>|null $metadata The store only writes what Metadata::toArray() returns */
            $metadata = $connection->convertToPHPValue($value, Types::JSON);

            return $metadata ?? [];
        });
    }

    public function store(Client $client): void
    {
        $metadata = $client->metadata;

        if (!$metadata->hasChanged()) {
            return;
        }

        $connection = ($this->connection)();
        $data = ['metadata' => $metadata->toArray()];
        $types = ['metadata' => Types::JSON];

        if ($connection->update(self::TABLE, $data, ['client_id' => $client->id], $types) > 0) {
            return;
        }

        // In a transaction, so a failing INSERT inside a transaction of the application rolls back to a savepoint where
        // DBAL uses them (always in DBAL 4). Otherwise PostgreSQL aborts the application's transaction
        try {
            $connection->transactional(static fn (Connection $connection) => $connection->insert(self::TABLE, ['client_id' => $client->id] + $data, $types));
        } catch (UniqueConstraintViolationException) {
            // A concurrent request inserted the row first, or the UPDATE didn't change it and MySQL counted no row
        }
    }

    public function configureSchema(Schema $schema, Connection $connection): void
    {
        if ($connection !== ($this->connection)()) {
            return;
        }

        $table = $schema->createTable(self::TABLE);
        $table->addColumn('client_id', Types::STRING, ['length' => 255]);
        $table->addColumn('metadata', Types::JSON, ['notnull' => false]);
        $table->setPrimaryKey(['client_id']);
    }
}
