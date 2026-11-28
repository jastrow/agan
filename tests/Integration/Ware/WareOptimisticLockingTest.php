<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ware;

use App\Entity\Ware;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class WareOptimisticLockingTest extends KernelTestCase
{
    use Factories;

    public function testZweiterSchreibvorgangMitVeralteterRevisionScheitert(): void
    {
        $ware = WareFactory::createOne();
        $id = $ware->getId();
        $em = $this->em();
        $em->clear();
        $geladen = $em->find(Ware::class, $id);
        self::assertInstanceOf(Ware::class, $geladen);
        $bestellung = BestellungFactory::createOne();

        $this->revisionHochzaehlen($id->toRfc4122());
        $geladen->sperren($bestellung, new \DateTimeImmutable('2026-05-01 13:00:00'));

        $this->expectException(OptimisticLockException::class);
        $em->flush();
    }

    public function testRevisionSteigtBeiAenderung(): void
    {
        $ware = WareFactory::createOne();
        $em = $this->em();
        self::assertSame(1, $ware->getRevision());

        $ware->sperren(BestellungFactory::createOne(), new \DateTimeImmutable('2026-05-01 13:00:00'));
        $em->flush();

        self::assertSame(2, $ware->getRevision());
    }

    public function testAenderungNurAmEigenschaftswertErhoehtRevision(): void
    {
        $warentyp = WarentypFactory::createOne();
        $eigenschaft = EigenschaftFactory::new()->ganzzahl('GB')->create(['warentyp' => $warentyp]);
        $modell = ModellFactory::createOne(['warentyp' => $warentyp]);
        $ware = WareFactory::new()
            ->mitEigenschaftswert($eigenschaft, 128)
            ->create(['version' => VersionFactory::createOne(['modell' => $modell])]);
        $em = $this->em();
        $revision = $ware->getRevision();

        $ware->setzeEigenschaftswert($eigenschaft, 256, new \DateTimeImmutable('2026-05-01'));
        $em->flush();

        self::assertSame($revision + 1, $ware->getRevision());
    }

    public function testFindMitVeralteterRevisionWirftOptimisticLockException(): void
    {
        $ware = WareFactory::createOne();
        $id = $ware->getId();
        $veraltet = $ware->getRevision();
        $this->revisionHochzaehlen($id->toRfc4122());
        $em = $this->em();
        $em->clear();

        $this->expectException(OptimisticLockException::class);
        $em->find(Ware::class, $id, LockMode::OPTIMISTIC, $veraltet);
    }

    private function revisionHochzaehlen(string $id): void
    {
        $this->em()->getConnection()->executeStatement('UPDATE ware SET revision = revision + 1 WHERE id = ?', [$id]);
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
