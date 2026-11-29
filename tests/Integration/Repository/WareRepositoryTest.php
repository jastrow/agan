<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Ware;
use App\Repository\WareRepository;
use App\Ware\WarenSortierung;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

use function Zenstruck\Foundry\Persistence\save;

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
        $verkauft = WareFactory::new()->verkauft()->create();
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

    public function testKatalogSeiteEnthaeltWederVerkaufteNochGeloeschteWaren(): void
    {
        $frei = WareFactory::createOne();
        WareFactory::new()->verkauft()->create();
        WareFactory::new()->geloescht()->create();

        $seite = $this->repository()->findeKatalogSeite(1, 10, WarenSortierung::EingestelltAmDesc);

        self::assertSame([$frei->getId()->toRfc4122()], $this->ids($seite->items));
        self::assertSame(1, $seite->total);
    }

    public function testKatalogSeiteEnthaeltGesperrteWare(): void
    {
        $gesperrt = WareFactory::new()->gesperrt()->create();

        $seite = $this->repository()->findeKatalogSeite(1, 10, WarenSortierung::EingestelltAmDesc);

        self::assertSame([$gesperrt->getId()->toRfc4122()], $this->ids($seite->items));
    }

    public function testKatalogSeiteEnthaeltWareMitGeloeschtemStammdatum(): void
    {
        $farbe = FarbeFactory::createOne();
        $ware = WareFactory::createOne(['farbe' => $farbe]);
        $farbe->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($farbe);
        $hersteller = $ware->getHersteller();
        $hersteller->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($hersteller);

        $seite = $this->repository()->findeKatalogSeite(1, 10, WarenSortierung::EingestelltAmDesc);

        self::assertSame([$ware->getId()->toRfc4122()], $this->ids($seite->items));
    }

    public function testKatalogSeiteFiltertNachWarentyp(): void
    {
        $treffer = WareFactory::createOne();
        WareFactory::createOne();

        $seite = $this->repository()->findeKatalogSeite(
            1,
            10,
            WarenSortierung::EingestelltAmDesc,
            warentyp: $treffer->getWarentyp()->getId(),
        );

        self::assertSame([$treffer->getId()->toRfc4122()], $this->ids($seite->items));
    }

    public function testKatalogSeiteFiltertNachHersteller(): void
    {
        $treffer = WareFactory::createOne();
        WareFactory::createOne();

        $seite = $this->repository()->findeKatalogSeite(
            1,
            10,
            WarenSortierung::EingestelltAmDesc,
            hersteller: $treffer->getHersteller()->getId(),
        );

        self::assertSame([$treffer->getId()->toRfc4122()], $this->ids($seite->items));
    }

    public function testKatalogSeiteFiltertNachModell(): void
    {
        $treffer = WareFactory::createOne();
        WareFactory::createOne();

        $seite = $this->repository()->findeKatalogSeite(
            1,
            10,
            WarenSortierung::EingestelltAmDesc,
            modell: $treffer->getModell()->getId(),
        );

        self::assertSame([$treffer->getId()->toRfc4122()], $this->ids($seite->items));
    }

    public function testKatalogSeiteFiltertNachVersion(): void
    {
        $treffer = WareFactory::createOne();
        WareFactory::createOne();

        $seite = $this->repository()->findeKatalogSeite(
            1,
            10,
            WarenSortierung::EingestelltAmDesc,
            version: $treffer->getVersion()->getId(),
        );

        self::assertSame([$treffer->getId()->toRfc4122()], $this->ids($seite->items));
    }

    public function testKatalogSeiteKombiniertFilterAlsUnd(): void
    {
        $hersteller = HerstellerFactory::createOne();
        $warentyp = WarentypFactory::createOne();
        $modell = ModellFactory::createOne(['hersteller' => $hersteller, 'warentyp' => $warentyp]);
        $andererTyp = ModellFactory::createOne(['hersteller' => $hersteller]);
        $treffer = WareFactory::createOne(['version' => VersionFactory::createOne(['modell' => $modell])]);
        WareFactory::createOne(['version' => VersionFactory::createOne(['modell' => $andererTyp])]);

        $seite = $this->repository()->findeKatalogSeite(
            1,
            10,
            WarenSortierung::EingestelltAmDesc,
            $warentyp->getId(),
            $hersteller->getId(),
            $modell->getId(),
        );

        self::assertSame([$treffer->getId()->toRfc4122()], $this->ids($seite->items));

        $keine = $this->repository()->findeKatalogSeite(
            1,
            10,
            WarenSortierung::EingestelltAmDesc,
            $warentyp->getId(),
            $andererTyp->getHersteller()->getId(),
            $andererTyp->getId(),
        );
        self::assertSame([], $keine->items);
    }

    public function testKatalogSeiteSortiertNachPreisAufUndAbsteigend(): void
    {
        $mittel = WareFactory::createOne(['preis' => 500]);
        $teuer = WareFactory::createOne(['preis' => 900]);
        $billig = WareFactory::createOne(['preis' => 100]);
        $repository = $this->repository();

        self::assertSame(
            [$billig->getId()->toRfc4122(), $mittel->getId()->toRfc4122(), $teuer->getId()->toRfc4122()],
            $this->ids($repository->findeKatalogSeite(1, 10, WarenSortierung::PreisAsc)->items),
        );
        self::assertSame(
            [$teuer->getId()->toRfc4122(), $mittel->getId()->toRfc4122(), $billig->getId()->toRfc4122()],
            $this->ids($repository->findeKatalogSeite(1, 10, WarenSortierung::PreisDesc)->items),
        );
    }

    public function testKatalogSeiteSortiertStandardmaessigNeuesteZuerst(): void
    {
        $alt = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-01-01')]);
        $neu = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-03-01')]);

        $seite = $this->repository()->findeKatalogSeite(1, 10, WarenSortierung::EingestelltAmDesc);

        self::assertSame([$neu->getId()->toRfc4122(), $alt->getId()->toRfc4122()], $this->ids($seite->items));
    }

    public function testGleicherPreisWirdStabilNachIdSortiert(): void
    {
        $waren = WareFactory::createMany(4, ['preis' => 700]);
        $ids = $this->ids($waren);
        sort($ids);
        $repository = $this->repository();

        self::assertSame($ids, $this->ids($repository->findeKatalogSeite(1, 10, WarenSortierung::PreisAsc)->items));
        self::assertSame(
            array_reverse($ids),
            $this->ids($repository->findeKatalogSeite(1, 10, WarenSortierung::PreisDesc)->items),
        );
    }

    public function testKatalogSeiteLaedtStammdatenOhneNachladen(): void
    {
        $eigenschaft = EigenschaftFactory::createOne();
        WareFactory::new()->mitEigenschaftswert($eigenschaft, 'x')->create();
        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $seite = $this->repository()->findeKatalogSeite(1, 10, WarenSortierung::EingestelltAmDesc);

        $ware = $seite->items[0];
        $referenzen = [
            $ware->getVersion(),
            $ware->getFarbe(),
            $ware->getModell(),
            $ware->getHersteller(),
            $ware->getWarentyp(),
        ];
        foreach ($referenzen as $objekt) {
            self::assertFalse((new \ReflectionClass($objekt))->isUninitializedLazyObject($objekt));
        }
        $werte = $ware->getEigenschaftswerte();
        self::assertInstanceOf(PersistentCollection::class, $werte);
        self::assertTrue($werte->isInitialized());
        $e = $werte->first()?->getEigenschaft();
        self::assertNotNull($e);
        self::assertFalse((new \ReflectionClass($e))->isUninitializedLazyObject($e));
    }

    public function testFindAktivMitDetailsLiefertVerkaufteWare(): void
    {
        $verkauft = WareFactory::new()->verkauft()->create();

        self::assertNotNull($this->repository()->findAktivMitDetails($verkauft->getId()));
    }

    public function testFindNachIdsLiefertAuchGeloeschteWarenIndiziertNachId(): void
    {
        $aktiv = WareFactory::createOne();
        $geloescht = WareFactory::new()->geloescht()->create();
        WareFactory::createOne();

        $gefunden = $this->repository()->findNachIds([$aktiv->getId(), $geloescht->getId(), Uuid::v7()]);

        self::assertSame(
            [$aktiv->getId()->toRfc4122(), $geloescht->getId()->toRfc4122()],
            array_keys($gefunden),
        );
        self::assertSame($geloescht, $gefunden[$geloescht->getId()->toRfc4122()]);
        self::assertSame([], $this->repository()->findNachIds([]));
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
