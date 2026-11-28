<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Eigenschaftswert;
use App\Entity\Ware;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use App\Ware\Zustand;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WarePersistenzTest extends KernelTestCase
{
    public function testBeispielwareIstVollstaendigAusDbLesbar(): void
    {
        $ware = $this->beispielware();
        $id = $ware->getId();
        $em = $this->em();
        $em->clear();

        $geladen = $em->find(Ware::class, $id);

        self::assertInstanceOf(Ware::class, $geladen);
        self::assertSame('Smartphone', $geladen->getWarentyp()->getName());
        self::assertSame('Apple', $geladen->getHersteller()->getName());
        self::assertSame('iPhone', $geladen->getModell()->getName());
        self::assertSame('13 pro max', $geladen->getVersion()->getName());
        self::assertSame('Obsidian', $geladen->getFarbe()->getName());
        self::assertSame(Zustand::SehrGut, $geladen->getZustand());
        self::assertSame(89900, $geladen->getPreis());
        self::assertSame('Wie neu, mit Originalverpackung.', $geladen->getBeschreibung());
        self::assertNull($geladen->getLockedUntil());
        self::assertNull($geladen->getLockedBy());
        self::assertFalse($geladen->isVerkauft());
        self::assertCount(1, $geladen->getEigenschaftswerte());
        $wert = $geladen->getEigenschaftswerte()->first();
        self::assertInstanceOf(Eigenschaftswert::class, $wert);
        self::assertSame('Speicher', $wert->getEigenschaft()->getName());
        self::assertSame('GB', $wert->getEigenschaft()->getEinheit());
        self::assertSame(256, $wert->getWert());
    }

    public function testZweiWarenReferenzierenDieselbenStammdatensaetze(): void
    {
        $version = VersionFactory::createOne();
        $farbe = FarbeFactory::createOne();
        $a = WareFactory::createOne(['version' => $version, 'farbe' => $farbe]);
        $b = WareFactory::createOne(['version' => $version, 'farbe' => $farbe]);
        $em = $this->em();
        $em->clear();

        $a = $em->find(Ware::class, $a->getId());
        $b = $em->find(Ware::class, $b->getId());

        self::assertNotNull($a);
        self::assertNotNull($b);
        self::assertSame($a->getVersion(), $b->getVersion());
        self::assertSame($a->getFarbe(), $b->getFarbe());
        self::assertSame($a->getHersteller(), $b->getHersteller());
        self::assertSame($a->getWarentyp(), $b->getWarentyp());
    }

    public function testNamensaenderungWirktInAllenWaren(): void
    {
        $version = VersionFactory::createOne();
        $a = WareFactory::createOne(['version' => $version]);
        $b = WareFactory::createOne(['version' => $version]);
        $em = $this->em();

        $version->getModell()->getHersteller()->umbenennen('Neuer Hersteller');
        $version->getModell()->getWarentyp()->umbenennen('Neuer Typ');
        $em->flush();
        $em->clear();

        foreach ([$a, $b] as $alt) {
            $ware = $em->find(Ware::class, $alt->getId());
            self::assertNotNull($ware);
            self::assertSame('Neuer Hersteller', $ware->getHersteller()->getName());
            self::assertSame('Neuer Typ', $ware->getWarentyp()->getName());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pflichtspalten(): iterable
    {
        $spalten = ['version_id', 'farbe_id', 'preis', 'zustand', 'beschreibung', 'eingestellt_am', 'geaendert_am'];
        foreach ($spalten as $spalte) {
            yield $spalte => [$spalte];
        }
    }

    #[DataProvider('pflichtspalten')]
    public function testPflichtreferenzOderPreisFehltScheitertAnDb(string $fehlendeSpalte): void
    {
        $zeile = $this->kopierteZeile(WareFactory::createOne());
        unset($zeile[$fehlendeSpalte]);

        $this->expectException(NotNullConstraintViolationException::class);
        $this->em()->getConnection()->insert('ware', $zeile);
    }

    public function testZweiterEigenschaftswertJeWareScheitertAnDb(): void
    {
        $ware = $this->beispielware();
        $wert = $ware->getEigenschaftswerte()->first();
        self::assertInstanceOf(Eigenschaftswert::class, $wert);
        $connection = $this->em()->getConnection();
        $zeile = $connection->fetchAssociative(
            'SELECT * FROM eigenschaftswert WHERE id = ?',
            [$wert->getId()->toRfc4122()],
        );
        self::assertIsArray($zeile);
        $zeile['id'] = '0198a000-0000-7000-8000-000000000001';

        $this->expectException(UniqueConstraintViolationException::class);
        $connection->insert('eigenschaftswert', $zeile);
    }

    public function testBestehendeWareMitGeloeschtemStammdatumBleibtLesbar(): void
    {
        $ware = $this->beispielware();
        $id = $ware->getId();
        $jetzt = new \DateTimeImmutable('2026-05-01');
        $ware->getVersion()->loeschen($jetzt);
        $ware->getFarbe()->loeschen($jetzt);
        $ware->getModell()->loeschen($jetzt);
        $ware->getHersteller()->loeschen($jetzt);
        $ware->getWarentyp()->loeschen($jetzt);
        $this->ersterWert($ware)->getEigenschaft()->loeschen($jetzt);
        $em = $this->em();
        $em->flush();
        $em->clear();

        $geladen = $em->find(Ware::class, $id);

        self::assertNotNull($geladen);
        self::assertSame('Apple', $geladen->getHersteller()->getName());
        self::assertTrue($geladen->getFarbe()->isGeloescht());
        self::assertSame(256, $this->ersterWert($geladen)->getWert());
    }

    public function testWertAktualisierenInEinemFlushVerletztUniqueNicht(): void
    {
        $ware = $this->beispielware();
        $eigenschaft = $this->ersterWert($ware)->getEigenschaft();
        $em = $this->em();

        $ware->setzeEigenschaftswert($eigenschaft, 512, new \DateTimeImmutable('2026-05-01'));
        $em->flush();
        $id = $ware->getId();
        $em->clear();

        $geladen = $em->find(Ware::class, $id);
        self::assertNotNull($geladen);
        self::assertCount(1, $geladen->getEigenschaftswerte());
        self::assertSame(512, $this->ersterWert($geladen)->getWert());
        self::assertSame(2, $geladen->getRevision());
    }

    private function beispielware(): Ware
    {
        $warentyp = WarentypFactory::createOne(['name' => 'Smartphone']);
        $speicher = EigenschaftFactory::new()->ganzzahl('GB')->pflicht()
            ->create(['warentyp' => $warentyp, 'name' => 'Speicher']);
        $modell = ModellFactory::createOne([
            'warentyp' => $warentyp,
            'hersteller' => HerstellerFactory::createOne(['name' => 'Apple']),
            'name' => 'iPhone',
        ]);

        return WareFactory::new()
            ->mitEigenschaftswert($speicher, 256)
            ->create([
                'version' => VersionFactory::createOne(['modell' => $modell, 'name' => '13 pro max']),
                'farbe' => FarbeFactory::createOne(['name' => 'Obsidian']),
                'zustand' => Zustand::SehrGut,
                'preis' => 89900,
                'beschreibung' => 'Wie neu, mit Originalverpackung.',
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function kopierteZeile(Ware $ware): array
    {
        $connection = $this->em()->getConnection();
        $zeile = $connection->fetchAssociative('SELECT * FROM ware WHERE id = ?', [$ware->getId()->toRfc4122()]);
        self::assertIsArray($zeile);
        $zeile['id'] = '0198a000-0000-7000-8000-000000000002';
        foreach ($zeile as $spalte => $wert) {
            if (\is_bool($wert)) {
                $zeile[$spalte] = $wert ? 'true' : 'false';
            }
        }

        return $zeile;
    }

    private function ersterWert(Ware $ware): Eigenschaftswert
    {
        $wert = $ware->getEigenschaftswerte()->first();
        self::assertInstanceOf(Eigenschaftswert::class, $wert);

        return $wert;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
