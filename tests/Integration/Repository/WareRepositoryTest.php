<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Ware;
use App\Repository\WareRepository;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WareRepositoryTest extends KernelTestCase
{
    public function testFindeSeiteSortiertNachEingestelltAmAbsteigend(): void
    {
        $alt = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-01-01')]);
        $neu = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-03-01')]);
        $mitte = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-02-01')]);

        $seite = $this->repository()->findeSeite(1, 10, false, null);

        self::assertSame(
            [$neu->getId()->toRfc4122(), $mitte->getId()->toRfc4122(), $alt->getId()->toRfc4122()],
            $this->ids($seite->items),
        );
        self::assertSame(3, $seite->total);
    }

    public function testFilterVerkauft(): void
    {
        $frei = WareFactory::createOne();
        $verkauft = WareFactory::new()->verkauftAn(CustomerFactory::createOne())->create();
        $repository = $this->repository();

        self::assertSame([$verkauft->getId()->toRfc4122()], $this->ids(
            $repository->findeSeite(1, 10, false, true)->items,
        ));
        self::assertSame([$frei->getId()->toRfc4122()], $this->ids(
            $repository->findeSeite(1, 10, false, false)->items,
        ));
        self::assertSame(2, $repository->findeSeite(1, 10, false, null)->total);
    }

    public function testFilterGeloescht(): void
    {
        $aktiv = WareFactory::createOne();
        $geloescht = WareFactory::new()->geloescht()->create();
        $repository = $this->repository();

        self::assertSame([$aktiv->getId()->toRfc4122()], $this->ids(
            $repository->findeSeite(1, 10, false, null)->items,
        ));
        self::assertSame([$geloescht->getId()->toRfc4122()], $this->ids(
            $repository->findeSeite(1, 10, true, null)->items,
        ));
    }

    public function testLimitZaehltWarenNichtJoinZeilen(): void
    {
        $warentyp = WarentypFactory::createOne();
        $modell = ModellFactory::createOne(['warentyp' => $warentyp]);
        $version = VersionFactory::createOne(['modell' => $modell]);
        $eigenschaften = EigenschaftFactory::createMany(3, ['warentyp' => $warentyp]);
        for ($i = 0; $i < 3; ++$i) {
            $factory = WareFactory::new()->with(['version' => $version]);
            foreach ($eigenschaften as $eigenschaft) {
                $factory = $factory->mitEigenschaftswert($eigenschaft, 'x');
            }
            $factory->create();
        }

        $seite = $this->repository()->findeSeite(1, 2, false, null);

        self::assertCount(2, $seite->items);
        self::assertSame(3, $seite->total);

        $zweite = $this->repository()->findeSeite(2, 2, false, null);
        self::assertCount(1, $zweite->items);
    }

    public function testFindeSeiteLaedtReferenzenUndEigenschaftswerteVorab(): void
    {
        $eigenschaft = EigenschaftFactory::createOne();
        WareFactory::new()->mitEigenschaftswert($eigenschaft, 'x')->create();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $seite = $this->repository()->findeSeite(1, 10, false, null);

        self::assertCount(1, $seite->items);
        $ware = $seite->items[0];
        self::assertInstanceOf(Ware::class, $ware);
        self::assertFalse((new \ReflectionClass($ware->getVersion()))->isUninitializedLazyObject($ware->getVersion()));
        self::assertFalse((new \ReflectionClass($ware->getFarbe()))->isUninitializedLazyObject($ware->getFarbe()));
        $modell = $ware->getModell();
        self::assertFalse((new \ReflectionClass($modell))->isUninitializedLazyObject($modell));
        $hersteller = $modell->getHersteller();
        self::assertFalse((new \ReflectionClass($hersteller))->isUninitializedLazyObject($hersteller));
        $warentyp = $modell->getWarentyp();
        self::assertFalse((new \ReflectionClass($warentyp))->isUninitializedLazyObject($warentyp));
        $werte = $ware->getEigenschaftswerte();
        self::assertInstanceOf(PersistentCollection::class, $werte);
        self::assertTrue($werte->isInitialized());
        $wert = $werte->first();
        self::assertNotFalse($wert);
        $e = $wert->getEigenschaft();
        self::assertFalse((new \ReflectionClass($e))->isUninitializedLazyObject($e));
    }

    public function testFindMitDetailsLiefertAuchGeloeschte(): void
    {
        $geloescht = WareFactory::new()->geloescht()->create();
        $repository = $this->repository();

        self::assertNotNull($repository->findMitDetails($geloescht->getId()));
        self::assertNull($repository->findAktivMitDetails($geloescht->getId()));
        self::assertNull($repository->findMitDetails(\Symfony\Component\Uid\Uuid::v7()));
    }

    private function repository(): WareRepository
    {
        $repository = self::getContainer()->get(WareRepository::class);
        self::assertInstanceOf(WareRepository::class, $repository);

        return $repository;
    }

    /**
     * @param list<Ware> $waren
     *
     * @return list<string>
     */
    private function ids(array $waren): array
    {
        return array_map(static fn (Ware $w): string => $w->getId()->toRfc4122(), $waren);
    }
}
