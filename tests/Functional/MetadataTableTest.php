<?php

declare(strict_types=1);

namespace Setono\ClientBundle\Tests\Functional;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\JsonType;
use Doctrine\DBAL\Types\StringType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\SchemaValidator;

/**
 * The bundle adds its table to the schema of the application's entity manager, so doctrine:migrations:diff and
 * doctrine:schema:update create it
 */
final class MetadataTableTest extends FunctionalTestCase
{
    /**
     * @test
     */
    public function it_adds_the_metadata_table_to_the_schema_of_an_entity_manager_on_the_default_connection(): void
    {
        $table = self::getSchema('default')->getTable('setono_client__metadata');

        // DBAL 3 keys the columns by name, DBAL 4 lists them
        $columnNames = [];
        foreach ($table->getColumns() as $column) {
            $columnNames[] = $column->getName();
        }
        self::assertSame(['client_id', 'metadata', 'created_at', 'updated_at'], $columnNames);

        $clientId = $table->getColumn('client_id');
        self::assertInstanceOf(StringType::class, $clientId->getType());
        self::assertSame(255, $clientId->getLength());
        self::assertTrue($clientId->getNotnull());

        $metadata = $table->getColumn('metadata');
        self::assertInstanceOf(JsonType::class, $metadata->getType());
        self::assertFalse($metadata->getNotnull());

        foreach (['created_at', 'updated_at'] as $name) {
            $column = $table->getColumn($name);
            self::assertInstanceOf(DateTimeImmutableType::class, $column->getType());
            self::assertTrue($column->getNotnull());
            self::assertSame('CURRENT_TIMESTAMP', $column->getDefault());
        }

        self::assertSame(['client_id'], $table->getPrimaryKey()?->getColumns());

        $indexedColumns = [];
        foreach ($table->getIndexes() as $index) {
            $indexedColumns[] = $index->getColumns();
        }
        self::assertContains(['updated_at'], $indexedColumns);
    }

    /**
     * @test
     */
    public function it_does_not_add_the_metadata_table_to_the_schema_of_an_entity_manager_on_another_connection(): void
    {
        self::assertFalse(self::getSchema('other')->hasTable('setono_client__metadata'));
    }

    /**
     * Otherwise every doctrine:migrations:diff would generate a migration
     *
     * @test
     */
    public function the_database_schema_matches_the_metadata_table(): void
    {
        self::assertTrue((new SchemaValidator(self::getEntityManager('default')))->schemaInSyncWithMetadata());
    }

    private static function getSchema(string $entityManagerName): Schema
    {
        $entityManager = self::getEntityManager($entityManagerName);

        return (new SchemaTool($entityManager))->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    private static function getEntityManager(string $name): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(sprintf('doctrine.orm.%s_entity_manager', $name));
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
