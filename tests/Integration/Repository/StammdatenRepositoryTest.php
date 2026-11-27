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
