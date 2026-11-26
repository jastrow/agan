<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ware;

use App\Entity\Warentyp;
use App\Ware\ValidierteSpeicherung;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ValidierteSpeicherungTest extends KernelTestCase
{
    public function testUngueltigeEntityWirftValidationFailedExceptionUndWirdNichtGespeichert(): void
    {
        self::bootKernel();
        $speicherung = self::getContainer()->get(ValidierteSpeicherung::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $ungueltig = new Warentyp('   ');

        try {
            $speicherung->speichern($ungueltig);
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertSame($ungueltig, $exception->getValue());
            self::assertCount(1, $exception->getViolations());
        }

        $entityManager->clear();
        self::assertNull($entityManager->find(Warentyp::class, $ungueltig->getId()));
    }

    public function testGueltigeEntityWirdGespeichert(): void
    {
        self::bootKernel();
        $speicherung = self::getContainer()->get(ValidierteSpeicherung::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $gueltig = new Warentyp('Smartphone');

        $speicherung->speichern($gueltig);

        $entityManager->clear();
        $geladen = $entityManager->find(Warentyp::class, $gueltig->getId());
        self::assertInstanceOf(Warentyp::class, $geladen);
        self::assertSame('Smartphone', $geladen->getName());
    }
}
