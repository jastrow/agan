<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ware;

use App\Entity\Ware;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\WareFactory;
use App\Ware\ValidierteSpeicherung;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Zenstruck\Foundry\Test\Factories;

final class WareVerkaufTest extends KernelTestCase
{
    use Factories;

    public function testVerkaufteWareOhneBestellungNichtSpeicherbar(): void
    {
        $ware = WareFactory::new()->verkauft()->create();
        $this->dbalSetzen($ware, 'bestellung_id = NULL');

        $this->assertNichtSpeicherbar($ware, 'bestellung');
    }

    public function testVerkaufteWareOhneVerkauftAmNichtSpeicherbar(): void
    {
        $ware = WareFactory::new()->verkauft()->create();
        $this->dbalSetzen($ware, 'verkauft_am = NULL');

        $this->assertNichtSpeicherbar($ware, 'verkauftAm');
    }

    public function testUnverkaufteWareMitBestellungNichtSpeicherbar(): void
    {
        $bestellung = BestellungFactory::new()->bestellt()->create();
        $ware = WareFactory::createOne();
        $this->dbalSetzen($ware, 'bestellung_id = \'' . $bestellung->getId()->toRfc4122() . '\'');

        $this->assertNichtSpeicherbar($ware, 'bestellung');
    }

    public function testVerkaufteWareBleibtMitBestellungOhneCustomerLesbar(): void
    {
        $bestellung = BestellungFactory::new()->bestellt()->create();
        $ware = WareFactory::new()->verkauft($bestellung)->create();
        $id = $ware->getId();
        $em = $this->em();
        $em->clear();

        $geladen = $em->find(Ware::class, $id);

        self::assertInstanceOf(Ware::class, $geladen);
        self::assertTrue($geladen->isVerkauft());
        self::assertEquals($bestellung->getId(), $geladen->getBestellungId());
    }

    private function assertNichtSpeicherbar(Ware $ware, string $feldpfad): void
    {
        $em = $this->em();
        $id = $ware->getId();
        $em->clear();
        $geladen = $em->find(Ware::class, $id);
        self::assertInstanceOf(Ware::class, $geladen);

        try {
            self::getContainer()->get(ValidierteSpeicherung::class)->speichern($geladen);
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            $pfade = [];
            foreach ($exception->getViolations() as $violation) {
                $pfade[] = $violation->getPropertyPath();
            }
            self::assertContains($feldpfad, $pfade);
        }
    }

    private function dbalSetzen(Ware $ware, string $zuweisung): void
    {
        $this->em()->getConnection()->executeStatement(
            'UPDATE ware SET ' . $zuweisung . ' WHERE id = ?',
            [$ware->getId()->toRfc4122()],
        );
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
