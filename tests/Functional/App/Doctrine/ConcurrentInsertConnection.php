<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional\App\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;

/**
 * Simulates a concurrent request from the same client: once armed, it inserts that client's metadata row right after
 * the next UPDATE, i.e. after the metadata store found no row to update and before it inserts one
 */
final class ConcurrentInsertConnection extends Connection
{
    private ?string $concurrentClientId = null;

    public function insertConcurrentlyAfterNextUpdate(string $clientId): void
    {
        $this->concurrentClientId = $clientId;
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

        if (null !== $this->concurrentClientId) {
            $this->insert($table, [
                'client_id' => $this->concurrentClientId,
                'metadata' => json_encode(['set_by' => 'concurrent request'], \JSON_THROW_ON_ERROR),
            ]);

            $this->concurrentClientId = null;
        }

        return $updated;
    }
}
