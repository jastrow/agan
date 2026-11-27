<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ware;

use App\Entity\Eigenschaft;
use App\Entity\Ware;
use App\Entity\Warentyp;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class WareValidierungTest extends KernelTestCase
{
    public function testPreisNullIstSpeicherbar(): void
    {
        self::assertCount(0, $this->validiere(WareFactory::new()->withoutPersisting()->create(['preis' => 0])));
    }

    public function testNegativerPreisNichtSpeicherbar(): void
    {
        $verstoesse = $this->validiere(WareFactory::new()->withoutPersisting()->create(['preis' => -1]));

        self::assertSame(['preis'], $this->pfade($verstoesse));
    }

    public function testLeereBeschreibungNichtSpeicherbar(): void
    {
        $verstoesse = $this->validiere(WareFactory::new()->withoutPersisting()->create(['beschreibung' => '  ']));

        self::assertSame(['beschreibung'], $this->pfade($verstoesse));
    }

    public function testPflichtEigenschaftOhneWertNichtSpeicherbar(): void
    {
        $warentyp = WarentypFactory::createOne();
        $pflicht = EigenschaftFactory::new()->pflicht()->create(['warentyp' => $warentyp, 'name' => 'Speicher']);
        $ware = $this->wareVon($warentyp);

        self::assertSame(['eigenschaftswerte'], $this->pfade($this->validiere($ware)));

        $ware->setzeEigenschaftswert($pflicht, 'viel', new \DateTimeImmutable());
        self::assertCount(0, $this->validiere($ware));
    }

    public function testGeloeschtePflichtEigenschaftIstNichtMehrPflicht(): void
    {
        $warentyp = WarentypFactory::createOne();
        EigenschaftFactory::new()->pflicht()->geloescht()->create(['warentyp' => $warentyp]);

        self::assertCount(0, $this->validiere($this->wareVon($warentyp)));
    }

    public function testFalscherDatentypNichtSpeicherbar(): void
    {
        $warentyp = WarentypFactory::createOne();
        $ganzzahl = EigenschaftFactory::new()->ganzzahl('GB')->create(['warentyp' => $warentyp]);
        $text = EigenschaftFactory::createOne(['warentyp' => $warentyp]);

        $ware = $this->wareVon($warentyp);
        $ware->setzeEigenschaftswert($ganzzahl, 'viel', new \DateTimeImmutable());
        self::assertCount(1, $this->validiere($ware));

        $ware = $this->wareVon($warentyp);
        $ware->setzeEigenschaftswert($text, 42, new \DateTimeImmutable());
        self::assertCount(1, $this->validiere($ware));

        $ware = $this->wareVon($warentyp);
        $ware->setzeEigenschaftswert($ganzzahl, 42, new \DateTimeImmutable());
        $ware->setzeEigenschaftswert($text, 'ok', new \DateTimeImmutable());
        self::assertCount(0, $this->validiere($ware));
    }

    public function testEigenschaftFremdenWarentypsNichtSpeicherbar(): void
    {
        $fremde = EigenschaftFactory::createOne();
        $ware = $this->wareVon(WarentypFactory::createOne());
        $ware->setzeEigenschaftswert($fremde, 'x', new \DateTimeImmutable());

        self::assertCount(1, $this->validiere($ware));
    }

    public function testPreisUeberMaximumIstUngueltig(): void
    {
        $ok = WareFactory::new()->withoutPersisting()->create(['preis' => Ware::PREIS_MAX]);
        self::assertCount(0, $this->validiere($ok));

        $zuTeuer = WareFactory::new()->withoutPersisting()->create(['preis' => Ware::PREIS_MAX + 1]);
        self::assertSame(['preis'], $this->pfade($this->validiere($zuTeuer)));
    }

    public function testWertGanzzahlAusserhalbInt32IstUngueltig(): void
    {
        $warentyp = WarentypFactory::createOne();
        $ganzzahl = EigenschaftFactory::new()->ganzzahl()->create(['warentyp' => $warentyp]);

        foreach ([2147483648, -2147483649] as $wert) {
            $ware = $this->wareVon($warentyp);
            $ware->setzeEigenschaftswert($ganzzahl, $wert, new \DateTimeImmutable());
            self::assertCount(1, $this->validiere($ware), (string) $wert);
        }

        foreach ([2147483647, -2147483648] as $wert) {
            $ware = $this->wareVon($warentyp);
            $ware->setzeEigenschaftswert($ganzzahl, $wert, new \DateTimeImmutable());
            self::assertCount(0, $this->validiere($ware), (string) $wert);
        }
    }

    public function testLeererTextwertErfuelltPflichtNicht(): void
    {
        $warentyp = WarentypFactory::createOne();
        $text = EigenschaftFactory::new()->pflicht()->create(['warentyp' => $warentyp]);

        foreach (['', '   '] as $wert) {
            $ware = $this->wareVon($warentyp);
            $ware->setzeEigenschaftswert($text, $wert, new \DateTimeImmutable());
            self::assertNotCount(0, $this->validiere($ware), "'{$wert}'");
        }
    }

    private function wareVon(Warentyp $warentyp): Ware
    {
        $modell = ModellFactory::createOne(['warentyp' => $warentyp]);
        $version = VersionFactory::createOne(['modell' => $modell]);

        return WareFactory::new()->withoutPersisting()->create(['version' => $version]);
    }

    private function validiere(Ware $ware): ConstraintViolationListInterface
    {
        return self::getContainer()->get(ValidatorInterface::class)->validate($ware);
    }

    /**
     * @return list<string>
     */
    private function pfade(ConstraintViolationListInterface $verstoesse): array
    {
        $pfade = [];
        foreach ($verstoesse as $verstoss) {
            $pfade[] = $verstoss->getPropertyPath();
        }

        return $pfade;
    }
}
