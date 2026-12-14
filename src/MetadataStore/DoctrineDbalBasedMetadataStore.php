<?php

declare(strict_types=1);

namespace Setono\ClientBundle\MetadataStore;

use Doctrine\DBAL\ArrayParameterType;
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

    private const PRUNE_BATCH_SIZE = 1_000;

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

        // A client without a row gets empty metadata
        $array = $metadata->toArray();
        if ([] === $array) {
            $connection->delete(self::TABLE, ['client_id' => $client->id]);

            return;
        }

        $now = self::now();
        $data = ['metadata' => $array, 'updated_at' => $now];
        $types = ['metadata' => Types::JSON, 'created_at' => Types::DATETIME_IMMUTABLE, 'updated_at' => Types::DATETIME_IMMUTABLE];

        if ($connection->update(self::TABLE, $data, ['client_id' => $client->id], $types) > 0) {
            return;
        }

        // In a transaction, so inside a transaction of the application a failed INSERT rolls back to a savepoint and the
        // UPDATE below can run, where DBAL uses savepoints (always in DBAL 4, with use_savepoints in DBAL 3). Where it
        // doesn't, DBAL marks the application's transaction rollback-only, and on PostgreSQL the UPDATE below fails,
        // because the database aborted the transaction
        try {
            $connection->transactional(static fn (Connection $connection) => $connection->insert(self::TABLE, ['client_id' => $client->id, 'created_at' => $now] + $data, $types));
        } catch (UniqueConstraintViolationException) {
            // A concurrent request inserted the row after the UPDATE above, so this request stores last and wins, as it does
            // when the row existed (ADR-0007). Once only: when MySQL counted no row for an UPDATE that didn't change the row,
            // this one counts none either
            $connection->update(self::TABLE, $data, ['client_id' => $client->id], $types);
        }
    }

    public function touch(string $clientId): void
    {
        ($this->connection)()->update(self::TABLE, ['updated_at' => self::now()], ['client_id' => $clientId], ['updated_at' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * Deletes a batch of rows per statement, so no statement locks many rows for long or makes replicas lag, even when
     * it deletes every row from before the upgrade, which all got the migration's timestamp. The SELECT locks nothing,
     * and the DELETE checks updated_at again, so it keeps a row that a request touched in between
     *
     * @return int the number of deleted rows
     */
    public function prune(\DateTimeInterface $updatedBefore): int
    {
        $connection = ($this->connection)();
        $updatedBefore = \DateTimeImmutable::createFromInterface($updatedBefore)->setTimezone(new \DateTimeZone('UTC'));

        $deleted = 0;

        while ([] !== $clientIds = self::selectClientIdsToPrune($connection, $updatedBefore)) {
            /** @var int $batchDeleted DBAL gives a numeric string only for a count beyond PHP_INT_MAX */
            $batchDeleted = $connection->executeStatement(
                sprintf('DELETE FROM %s WHERE client_id IN (?) AND updated_at < ?', self::TABLE),
                [$clientIds, $updatedBefore],
                [ArrayParameterType::STRING, Types::DATETIME_IMMUTABLE],
            );

            $deleted += $batchDeleted;
        }

        return $deleted;
    }

    /**
     * @return list<mixed>
     */
    private static function selectClientIdsToPrune(Connection $connection, \DateTimeImmutable $updatedBefore): array
    {
        return $connection->createQueryBuilder()
            ->select('client_id')
            ->from(self::TABLE)
            ->where('updated_at < :updated_before')
            ->setParameter('updated_before', $updatedBefore, Types::DATETIME_IMMUTABLE)
            ->setMaxResults(self::PRUNE_BATCH_SIZE)
            ->executeQuery()
            ->fetchFirstColumn();
    }

    public function configureSchema(Schema $schema, Connection $connection): void
    {
        if ($connection !== ($this->connection)()) {
            return;
        }

        $table = $schema->createTable(self::TABLE);
        $table->addColumn('client_id', Types::STRING, ['length' => 255]);
        $table->addColumn('metadata', Types::JSON, ['notnull' => false]);

        // The store writes both in UTC. The default fills them for the rows that exist when the columns are added
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['default' => 'CURRENT_TIMESTAMP']);
        $table->addColumn('updated_at', Types::DATETIME_IMMUTABLE, ['default' => 'CURRENT_TIMESTAMP']);
        $table->setPrimaryKey(['client_id']);
        $table->addIndex(['updated_at']);
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
