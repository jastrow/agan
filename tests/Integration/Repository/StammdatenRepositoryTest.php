<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Stammdatum;
use App\Repository\AktivFindbar;
use App\Repository\EigenschaftRepository;
use App\Repository\FarbeRepository;
use App\Repository\HerstellerRepository;
use App\Repository\ModellRepository;
use App\Repository\VersionRepository;
use App\Repository\WarentypRepository;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WarentypFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

use function Zenstruck\Foundry\Persistence\save;

final class StammdatenRepositoryTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{class-string<PersistentObjectFactory<covariant object>>, class-string}>
     */
    public static function ressourcen(): iterable
    {
        yield 'hersteller' => [HerstellerFactory::class, HerstellerRepository::class];
        yield 'warentyp' => [WarentypFactory::class, WarentypRepository::class];
        yield 'farbe' => [FarbeFactory::class, FarbeRepository::class];
        yield 'modell' => [ModellFactory::class, ModellRepository::class];
        yield 'version' => [VersionFactory::class, VersionRepository::class];
        yield 'eigenschaft' => [EigenschaftFactory::class, EigenschaftRepository::class];
    }

    /**
     * @return iterable<string, array{class-string<PersistentObjectFactory<covariant object>>, string, list<string>}>
     */
    public static function referenzen(): iterable
    {
        yield 'modell' => [ModellFactory::class, ModellRepository::class, ['getHersteller', 'getWarentyp']];
        yield 'version' => [VersionFactory::class, VersionRepository::class, ['getModell']];
        yield 'eigenschaft' => [EigenschaftFactory::class, EigenschaftRepository::class, ['getWarentyp']];
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     * @param list<string>                                            $getter
     */
    #[DataProvider('referenzen')]
    public function testListeLaedtReferenzenOhneLazyLoading(
        string $factory,
        string $repositoryClass,
        array $getter,
    ): void {
        $factory::createOne(['name' => 'A']);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();

        $seite = $this->repository($repositoryClass)->findeSeite(1, 20, false);

        self::assertCount(1, $seite->items);
        foreach ($getter as $methode) {
            $referenz = $seite->items[0]->{$methode}();
            self::assertIsObject($referenz);
            self::assertFalse($em->isUninitializedObject($referenz), $methode . ' wurde nicht per Fetch-Join geladen.');
        }
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('ressourcen')]
    public function testFindeSeiteLiefertNurAktiveSortiertNachName(string $factory, string $repositoryClass): void
    {
        $factory::createOne(['name' => 'Zeta']);
        $factory::createOne(['name' => 'Alpha']);
        $factory::new()->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Beta']);

        $seite = $this->repository($repositoryClass)->findeSeite(1, 20, false);

        self::assertSame(['Alpha', 'Zeta'], $this->namen($seite->items));
        self::assertSame(2, $seite->total);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('ressourcen')]
    public function testFindeSeiteGeloeschtLiefertNurGeloeschte(string $factory, string $repositoryClass): void
    {
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $seite = $this->repository($repositoryClass)->findeSeite(1, 20, true);

        self::assertSame(['Weg'], $this->namen($seite->items));
        self::assertSame(1, $seite->total);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('ressourcen')]
    public function testFindeSeiteLiefertTotalUnabhaengigVonLimit(string $factory, string $repositoryClass): void
    {
        foreach (['A', 'B', 'C'] as $name) {
            $factory::createOne(['name' => $name]);
        }

        $repository = $this->repository($repositoryClass);
        $erste = $repository->findeSeite(1, 2, false);
        $zweite = $repository->findeSeite(2, 2, false);

        self::assertSame(['A', 'B'], $this->namen($erste->items));
        self::assertSame(['C'], $this->namen($zweite->items));
        self::assertSame(3, $erste->total);
        self::assertSame(3, $zweite->total);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     * @param class-string                                            $repositoryClass
     */
    #[DataProvider('ressourcen')]
    public function testFindAktivIgnoriertGeloeschte(string $factory, string $repositoryClass): void
    {
        $aktiv = $factory::createOne(['name' => 'Aktiv']);
        $geloescht = $factory::new()
            ->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])
            ->create(['name' => 'Weg']);
        self::assertInstanceOf(Stammdatum::class, $aktiv);
        self::assertInstanceOf(Stammdatum::class, $geloescht);

        $repository = $this->repository($repositoryClass);

        self::assertSame($aktiv->getId()->toRfc4122(), $repository->findAktiv($aktiv->getId())?->getId()->toRfc4122());
        self::assertNull($repository->findAktiv($geloescht->getId()));
    }

    public function testModellKatalogSeiteFiltersByHerstellerAndWarentypCombined(): void
    {
        $h1 = HerstellerFactory::createOne(['name' => 'H1']);
        $h2 = HerstellerFactory::createOne(['name' => 'H2']);
        $w1 = WarentypFactory::createOne(['name' => 'W1']);
        $w2 = WarentypFactory::createOne(['name' => 'W2']);
        ModellFactory::createOne(['name' => 'Treffer', 'hersteller' => $h1, 'warentyp' => $w1]);
        ModellFactory::createOne(['name' => 'FalscherTyp', 'hersteller' => $h1, 'warentyp' => $w2]);
        ModellFactory::createOne(['name' => 'FalscherHersteller', 'hersteller' => $h2, 'warentyp' => $w1]);
        $repository = $this->modellRepository();

        $nachHersteller = $repository->findeKatalogSeite(1, 20, $h1->getId(), null);
        self::assertSame(['FalscherTyp', 'Treffer'], $this->namen($nachHersteller->items));
        $nachWarentyp = $repository->findeKatalogSeite(1, 20, null, $w1->getId());
        self::assertSame(['FalscherHersteller', 'Treffer'], $this->namen($nachWarentyp->items));
        $seite = $repository->findeKatalogSeite(1, 20, $h1->getId(), $w1->getId());
        self::assertSame(['Treffer'], $this->namen($seite->items));
        self::assertSame(1, $seite->total);
        self::assertSame(3, $repository->findeKatalogSeite(1, 20, null, null)->total);
    }

    public function testModellKatalogSeiteKeepsActiveModellOfDeletedHersteller(): void
    {
        $hersteller = HerstellerFactory::createOne(['name' => 'Weg']);
        ModellFactory::createOne(['name' => 'Aktiv', 'hersteller' => $hersteller]);
        $hersteller->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($hersteller);

        $seite = $this->modellRepository()->findeKatalogSeite(1, 20, $hersteller->getId(), null);

        self::assertSame(['Aktiv'], $this->namen($seite->items));
    }

    public function testModellKatalogSeiteOmitsDeletedModellAndSortsByName(): void
    {
        ModellFactory::createOne(['name' => 'Zeta']);
        ModellFactory::createOne(['name' => 'Alpha']);
        ModellFactory::new()->geloescht()->create(['name' => 'Beta']);

        $seite = $this->modellRepository()->findeKatalogSeite(1, 20, null, null);

        self::assertSame(['Alpha', 'Zeta'], $this->namen($seite->items));
        self::assertSame(2, $seite->total);
    }

    public function testVersionKatalogSeiteFiltersByModell(): void
    {
        $m1 = ModellFactory::createOne(['name' => 'M1']);
        $m2 = ModellFactory::createOne(['name' => 'M2']);
        VersionFactory::createOne(['name' => 'B', 'modell' => $m1]);
        VersionFactory::createOne(['name' => 'A', 'modell' => $m1]);
        VersionFactory::createOne(['name' => 'C', 'modell' => $m2]);
        $repository = $this->versionRepository();

        self::assertSame(['A', 'B'], $this->namen($repository->findeKatalogSeite(1, 20, $m1->getId())->items));
        self::assertSame(3, $repository->findeKatalogSeite(1, 20, null)->total);
    }

    public function testVersionKatalogSeiteKeepsActiveVersionOfDeletedModell(): void
    {
        $modell = ModellFactory::createOne(['name' => 'Weg']);
        VersionFactory::createOne(['name' => 'Aktiv', 'modell' => $modell]);
        $modell->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($modell);

        $seite = $this->versionRepository()->findeKatalogSeite(1, 20, $modell->getId());

        self::assertSame(['Aktiv'], $this->namen($seite->items));
    }

    public function testFindeAlleAktivFarbenLiefertAlleNichtGeloeschtenSortiertNachName(): void
    {
        FarbeFactory::createOne(['name' => 'Rot']);
        FarbeFactory::createOne(['name' => 'Blau']);
        FarbeFactory::new()->geloescht()->create(['name' => 'Gruen']);
        $repository = $this->repository(FarbeRepository::class);
        self::assertInstanceOf(FarbeRepository::class, $repository);

        self::assertSame(['Blau', 'Rot'], $this->namen($repository->findeAlleAktiv()));
    }

    public function testFindeAuswahlNurAktiveKetteSortiertOhneLazyLoading(): void
    {
        $apple = HerstellerFactory::createOne(['name' => 'Apple']);
        $acer = HerstellerFactory::createOne(['name' => 'Acer']);
        $phone = ModellFactory::createOne(['name' => 'Phone', 'hersteller' => $apple]);
        $aspire = ModellFactory::createOne(['name' => 'Aspire', 'hersteller' => $acer]);
        VersionFactory::createOne(['name' => 'Pro', 'modell' => $phone]);
        VersionFactory::createOne(['name' => 'Air', 'modell' => $phone]);
        VersionFactory::createOne(['name' => 'Eins', 'modell' => $aspire]);
        VersionFactory::new()->geloescht()->create(['name' => 'Weg', 'modell' => $phone]);
        $geloeschtesModell = ModellFactory::createOne();
        VersionFactory::createOne(['name' => 'GeloeschtesModell', 'modell' => $geloeschtesModell]);
        $geloeschterHersteller = HerstellerFactory::createOne();
        VersionFactory::createOne([
            'name' => 'GeloeschterHersteller',
            'modell' => ModellFactory::createOne(['hersteller' => $geloeschterHersteller]),
        ]);
        $geloeschtesModell->loeschen(new \DateTimeImmutable('2026-01-01'));
        $geloeschterHersteller->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($geloeschtesModell);
        save($geloeschterHersteller);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();

        $auswahl = $this->versionRepository()->findeAuswahl();

        self::assertSame(['Eins', 'Air', 'Pro'], $this->namen($auswahl));
        foreach ($auswahl as $version) {
            $modell = $version->getModell();
            self::assertFalse($em->isUninitializedObject($modell));
            self::assertFalse($em->isUninitializedObject($modell->getHersteller()));
            self::assertFalse($em->isUninitializedObject($modell->getWarentyp()));
        }
    }

    private function modellRepository(): ModellRepository
    {
        $repository = self::getContainer()->get(ModellRepository::class);
        self::assertInstanceOf(ModellRepository::class, $repository);

        return $repository;
    }

    private function versionRepository(): VersionRepository
    {
        $repository = self::getContainer()->get(VersionRepository::class);
        self::assertInstanceOf(VersionRepository::class, $repository);

        return $repository;
    }

    /**
     * @param class-string $repositoryClass
     *
     * @return HerstellerRepository|WarentypRepository|FarbeRepository
     *     |ModellRepository|VersionRepository|EigenschaftRepository
     */
    private function repository(string $repositoryClass): AktivFindbar
    {
        $repository = self::getContainer()->get($repositoryClass);
        self::assertInstanceOf(AktivFindbar::class, $repository);
        self::assertTrue(
            $repository instanceof HerstellerRepository
            || $repository instanceof WarentypRepository
            || $repository instanceof FarbeRepository
            || $repository instanceof ModellRepository
            || $repository instanceof VersionRepository
            || $repository instanceof EigenschaftRepository,
        );

        return $repository;
    }

    /**
     * @param list<Stammdatum> $items
     *
     * @return list<string>
     */
    private function namen(array $items): array
    {
        return array_map(static fn (Stammdatum $s): string => $s->getName(), $items);
    }
}
