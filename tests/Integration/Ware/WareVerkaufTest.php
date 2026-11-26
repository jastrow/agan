<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ware;

use App\Entity\Customer;
use App\Entity\Ware;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Ware\ValidierteSpeicherung;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Zenstruck\Foundry\Test\Factories;

final class WareVerkaufTest extends KernelTestCase
{
    use Factories;

    public function testVerkaufteWareOhneKaeuferNichtSpeicherbar(): void
    {
        $kaeufer = CustomerFactory::createOne();
        $ware = WareFactory::new()->verkauftAn($kaeufer)->create();
        $this->dbalSetzen($ware, 'kaeufer_id = NULL');

        $this->assertNichtSpeicherbar($ware, 'kaeufer');
    }

    public function testVerkaufteWareOhneVerkauftAmNichtSpeicherbar(): void
    {
        $ware = WareFactory::new()->verkauftAn(CustomerFactory::createOne())->create();
        $this->dbalSetzen($ware, 'verkauft_am = NULL');

        $this->assertNichtSpeicherbar($ware, 'verkauftAm');
    }

    public function testUnverkaufteWareMitKaeuferNichtSpeicherbar(): void
    {
        $kaeufer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $this->dbalSetzen($ware, 'kaeufer_id = \'' . $kaeufer->getId()->toRfc4122() . '\'');

        $this->assertNichtSpeicherbar($ware, 'kaeufer');
    }

    public function testSoftGeloeschterKaeuferBleibtReferenziertUndWareLesbar(): void
    {
        $kaeufer = CustomerFactory::createOne();
        $ware = WareFactory::new()->verkauftAn($kaeufer)->create();
        $id = $ware->getId();
        $kaeuferId = $kaeufer->getId();
        $em = $this->em();

        $kaeufer->markDeleted(new \DateTimeImmutable('2026-06-01'));
        $em->flush();
        $em->clear();

        $geladen = $em->find(Ware::class, $id);
        self::assertInstanceOf(Ware::class, $geladen);
        self::assertTrue($geladen->isVerkauft());
        $referenz = $geladen->getKaeufer();
        self::assertInstanceOf(Customer::class, $referenz);
        self::assertTrue($referenz->getId()->equals($kaeuferId));
        self::assertTrue($referenz->isDeleted());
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
