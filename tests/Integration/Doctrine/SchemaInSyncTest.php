<?php

declare(strict_types=1);

namespace App\Tests\Integration\Doctrine;

use Doctrine\DBAL\Schema\AbstractAsset;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaValidator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SchemaInSyncTest extends KernelTestCase
{
    public function testMappingUndDatenbankschemaSindInSync(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        // Die Versionstabelle der Migrations gehört nicht zum Entity-Mapping (wie bei doctrine:schema:validate).
        $entityManager->getConnection()->getConfiguration()->setSchemaAssetsFilter(
            static fn (string|AbstractAsset $asset): bool => !str_contains(
                $asset instanceof AbstractAsset ? $asset->getName() : $asset,
                'doctrine_migration_versions',
            ),
        );
        $validator = new SchemaValidator($entityManager);

        self::assertSame([], $validator->validateMapping(), 'Mapping fehlerhaft.');
        self::assertTrue(
            $validator->schemaInSyncWithMetadata(),
            "Schema nicht in sync. Fehlende Migration:\n" . implode("\n", $validator->getUpdateSchemaList()),
        );
    }
}
