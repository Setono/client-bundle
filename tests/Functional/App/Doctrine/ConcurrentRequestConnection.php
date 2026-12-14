<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional\App\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;

/**
 * Simulates a concurrent request from a client. Once armed, it either inserts that client's metadata row right after
 * the next UPDATE, i.e. after the metadata store found no row to update and before it inserts one, or touches that
 * client's row right before the next statement, e.g. between the SELECT and the DELETE of a prune
 */
final class ConcurrentRequestConnection extends Connection
{
    /**
     * The created_at and updated_at of the row that the concurrent request inserts, as a Unix timestamp
     */
    public const INSERTED_AT = 1_000_000_000;

    private ?string $insertedClientId = null;

    private ?string $touchedClientId = null;

    public function insertConcurrentlyAfterNextUpdate(string $clientId): void
    {
        $this->insertedClientId = $clientId;
    }

    public function touchConcurrentlyBeforeNextStatement(string $clientId): void
    {
        $this->touchedClientId = $clientId;
    }

    /**
     * Untyped $table, and $criteria optional, because DBAL 3 declares them so
     *
     * @param string $table
     * @param array<string, mixed> $data
     * @param array<string, mixed> $criteria
     * @param array<int<0,max>, string|ParameterType|Type>|array<string, string|ParameterType|Type> $types
     */
    public function update($table, array $data, array $criteria = [], array $types = []): int|string
    {
        $updated = parent::update($table, $data, $criteria, $types);

        if (null !== $this->insertedClientId) {
            $insertedAt = gmdate('Y-m-d H:i:s', self::INSERTED_AT);

            $this->insert($table, [
                'client_id' => $this->insertedClientId,
                'metadata' => json_encode(['set_by' => 'concurrent request'], \JSON_THROW_ON_ERROR),
                'created_at' => $insertedAt,
                'updated_at' => $insertedAt,
            ]);

            $this->insertedClientId = null;
        }

        return $updated;
    }

    /**
     * Untyped $sql, because DBAL 3 declares it so
     *
     * @param string $sql
     * @param list<mixed>|array<string, mixed> $params
     * @param array<int<0,max>, string|ParameterType|Type|ArrayParameterType>|array<string, string|ParameterType|Type|ArrayParameterType> $types
     */
    public function executeStatement($sql, array $params = [], array $types = []): int|string
    {
        if (null !== $this->touchedClientId) {
            $clientId = $this->touchedClientId;
            $this->touchedClientId = null;

            $this->update('setono_client__metadata', [
                'updated_at' => new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            ], [
                'client_id' => $clientId,
            ], [
                'updated_at' => Types::DATETIME_IMMUTABLE,
            ]);
        }

        return parent::executeStatement($sql, $params, $types);
    }
}
