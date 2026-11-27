<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Repository\EigenschaftswertRepository;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\WareFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EigenschaftswertRepositoryTest extends KernelTestCase
{
    public function testExistiertFuerEigenschaft(): void
    {
        $mitWert = EigenschaftFactory::createOne();
        $ohneWert = EigenschaftFactory::createOne();
        $nurGeloeschteWare = EigenschaftFactory::createOne();
        WareFactory::new()->mitEigenschaftswert($mitWert, 'x')->create();
        WareFactory::new()->geloescht()->mitEigenschaftswert($nurGeloeschteWare, 'y')->create();

        $repository = self::getContainer()->get(EigenschaftswertRepository::class);
        self::assertInstanceOf(EigenschaftswertRepository::class, $repository);

        self::assertTrue($repository->existiertFuer($mitWert));
        self::assertFalse($repository->existiertFuer($ohneWert));
        self::assertTrue($repository->existiertFuer($nurGeloeschteWare));
    }
}
