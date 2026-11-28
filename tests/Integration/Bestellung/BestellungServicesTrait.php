<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use App\Bestellung\BestellungAbbrechen;
use App\Bestellung\BestellungAbschliessen;
use App\Bestellung\BestellungStarten;
use App\Bestellung\Bestelleingabe;
use App\Bestellung\Kaeufer;
use App\Entity\Bestellung;
use App\Entity\Ware;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Holt die Bestell-Services aus dem Container.
 */
trait BestellungServicesTrait
{
    private function starter(): BestellungStarten
    {
        return self::getContainer()->get(BestellungStarten::class);
    }

    private function starten(Kaeufer $kaeufer, Ware ...$waren): Bestellung
    {
        return $this->starter()->starten($kaeufer, array_map(
            static fn (Ware $ware): Bestelleingabe => new Bestelleingabe($ware->getId(), $ware->getPreis()),
            array_values($waren),
        ));
    }

    private function abschliesser(): BestellungAbschliessen
    {
        return self::getContainer()->get(BestellungAbschliessen::class);
    }

    private function abbrecher(): BestellungAbbrechen
    {
        return self::getContainer()->get(BestellungAbbrechen::class);
    }

    /** @return array{locked_by: ?string, locked_until: ?string, verkauft: bool, verkauft_am: ?string, bestellung_id: ?string} */
    private function wareZeile(Ware $ware): array
    {
        $zeile = $this->connection()->fetchAssociative(
            'SELECT locked_by, locked_until, verkauft, verkauft_am, bestellung_id FROM ware WHERE id = ?',
            [$ware->getId()->toRfc4122()],
        );
        self::assertIsArray($zeile);

        return [
            'locked_by' => $zeile['locked_by'],
            'locked_until' => $zeile['locked_until'],
            'verkauft' => (bool) $zeile['verkauft'],
            'verkauft_am' => $zeile['verkauft_am'],
            'bestellung_id' => $zeile['bestellung_id'],
        ];
    }

    /** @return array{status: string, abgeschlossen_am: ?string, summe: int} */
    private function bestellungZeile(Bestellung $bestellung): array
    {
        $zeile = $this->connection()->fetchAssociative(
            'SELECT status, abgeschlossen_am, summe FROM bestellung WHERE id = ?',
            [$bestellung->getId()->toRfc4122()],
        );
        self::assertIsArray($zeile);

        return [
            'status' => $zeile['status'],
            'abgeschlossen_am' => $zeile['abgeschlossen_am'],
            'summe' => (int) $zeile['summe'],
        ];
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
