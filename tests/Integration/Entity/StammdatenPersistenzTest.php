<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Eigenschaft;
use App\Entity\Farbe;
use App\Entity\Hersteller;
use App\Entity\Modell;
use App\Entity\Version;
use App\Entity\Warentyp;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WarentypFactory;
use App\Ware\EigenschaftDatentyp;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class StammdatenPersistenzTest extends KernelTestCase
{
    /**
     * Jeder Datensatz legt einen Bestand an und liefert einen noch nicht gespeicherten Doppelgänger.
     *
     * @return iterable<string, array{\Closure(): object}>
     */
    public static function doppelte(): iterable
    {
        yield 'Warentyp' => [static function (): object {
            WarentypFactory::createOne(['name' => 'Laptop']);

            return new Warentyp('Laptop');
        }];
        yield 'Warentyp (Bestand gelöscht)' => [static function (): object {
            WarentypFactory::new()->geloescht()->create(['name' => 'Laptop']);

            return new Warentyp(' Laptop ');
        }];
        yield 'Hersteller' => [static function (): object {
            HerstellerFactory::createOne(['name' => 'Dell']);

            return new Hersteller('Dell');
        }];
        yield 'Modell' => [static function (): object {
            $modell = ModellFactory::createOne(['name' => 'XPS 13']);

            return new Modell($modell->getHersteller(), $modell->getWarentyp(), 'XPS 13');
        }];
        yield 'Version' => [static function (): object {
            $version = VersionFactory::createOne(['name' => '512 GB']);

            return new Version($version->getModell(), '512 GB');
        }];
        yield 'Farbe' => [static function (): object {
            FarbeFactory::createOne(['name' => 'Schwarz']);

            return new Farbe('Schwarz');
        }];
        yield 'Eigenschaft' => [static function (): object {
            $eigenschaft = EigenschaftFactory::createOne(['name' => 'Speicher']);

            return new Eigenschaft($eigenschaft->getWarentyp(), 'Speicher', EigenschaftDatentyp::Text);
        }];
    }

    /**
     * @param \Closure(): object $erzeugeDoppelten
     */
    #[DataProvider('doppelte')]
    public function testDoppelterNameImKontextWirdVomValidatorAbgelehnt(\Closure $erzeugeDoppelten): void
    {
        self::bootKernel();
        $doppelter = $erzeugeDoppelten();

        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($doppelter);

        self::assertCount(1, $violations);
        self::assertSame('name', $violations->get(0)->getPropertyPath());
    }

    /**
     * @param \Closure(): object $erzeugeDoppelten
     */
    #[DataProvider('doppelte')]
    public function testDoppelterNameScheitertAnDbUniqueConstraint(\Closure $erzeugeDoppelten): void
    {
        self::bootKernel();
        $doppelter = $erzeugeDoppelten();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $this->expectException(UniqueConstraintViolationException::class);

        $entityManager->persist($doppelter);
        $entityManager->flush();
    }

    public function testGleicherNameInAnderemKontextIstErlaubt(): void
    {
        self::bootKernel();
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $modell = ModellFactory::createOne(['name' => 'Pro']);
        $anderesModell = new Modell(HerstellerFactory::createOne(), $modell->getWarentyp(), 'Pro');
        $anderesModellAnderesWarentyp = new Modell($modell->getHersteller(), WarentypFactory::createOne(), 'Pro');
        $version = VersionFactory::createOne(['name' => '128 GB', 'modell' => $modell]);
        $andereVersion = new Version($anderesModell, '128 GB');
        $eigenschaft = EigenschaftFactory::createOne(['name' => 'Speicher']);
        $andereEigenschaft = new Eigenschaft(WarentypFactory::createOne(), 'Speicher', EigenschaftDatentyp::Text);

        $neue = [$anderesModell, $anderesModellAnderesWarentyp, $andereVersion, $andereEigenschaft];
        foreach ($neue as $entity) {
            self::assertCount(0, $validator->validate($entity));
            $entityManager->persist($entity);
        }
        $entityManager->flush();

        self::assertNotSame($version->getId(), $andereVersion->getId());
        self::assertNotSame($eigenschaft->getId(), $andereEigenschaft->getId());
    }

    public function testZweiterWarentypLaptopMitEigenenEigenschaftenSpeicherbar(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $smartphone = WarentypFactory::createOne(['name' => 'Smartphone']);
        EigenschaftFactory::createOne(['warentyp' => $smartphone, 'name' => 'Speicher']);

        $laptop = new Warentyp('Laptop');
        $entityManager->persist($laptop);
        $entityManager->persist(
            new Eigenschaft($laptop, 'Bildschirmgröße', EigenschaftDatentyp::Ganzzahl, 'Zoll', true),
        );
        $entityManager->persist(new Eigenschaft($laptop, 'Speicher', EigenschaftDatentyp::Ganzzahl, 'GB'));
        $entityManager->persist(new Modell(HerstellerFactory::createOne(['name' => 'Dell']), $laptop, 'XPS 13'));
        $entityManager->flush();
        $laptopId = $laptop->getId();
        $smartphoneId = $smartphone->getId();
        $entityManager->clear();

        $geladenerLaptop = $entityManager->find(Warentyp::class, $laptopId);
        $geladenesSmartphone = $entityManager->find(Warentyp::class, $smartphoneId);
        self::assertInstanceOf(Warentyp::class, $geladenerLaptop);
        self::assertInstanceOf(Warentyp::class, $geladenesSmartphone);
        self::assertCount(2, $geladenerLaptop->getEigenschaften());
        self::assertCount(1, $geladenesSmartphone->getEigenschaften());
        $bildschirm = $geladenerLaptop->getEigenschaften()->findFirst(
            static fn (int $key, Eigenschaft $e): bool => $e->getName() === 'Bildschirmgröße',
        );
        self::assertNotNull($bildschirm);
        self::assertSame(EigenschaftDatentyp::Ganzzahl, $bildschirm->getDatentyp());
        self::assertSame('Zoll', $bildschirm->getEinheit());
        self::assertTrue($bildschirm->isPflicht());
    }
}
