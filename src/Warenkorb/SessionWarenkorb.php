<?php

declare(strict_types=1);

namespace App\Warenkorb;

use App\Bestellung\GastBestellungSitzung;
use App\Entity\Warenkorb;
use App\Repository\WareRepository;
use App\Warenkorb\Ansicht\AnsichtBauer;
use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Warenkorb eines anonymen Besuchers in der Session. Gleiche Regeln wie der Datenbank-Warenkorb,
 * aber ohne Zugriff auf dessen Tabellen. In der Session liegen nur Skalare.
 */
final readonly class SessionWarenkorb
{
    public const string SESSION_KEY = 'warenkorb';

    public function __construct(
        private RequestStack $requestStack,
        private WareRepository $wareRepository,
        private HinzufuegenRegel $regel,
        private ClockInterface $clock,
        private AnsichtBauer $ansichtBauer,
        private GastBestellungSitzung $gastBestellung,
    ) {
    }

    /**
     * @throws Exception\WareNichtGefunden
     * @throws \App\Ware\WareVerkauft
     * @throws Exception\WarenkorbVoll
     */
    public function hinzufuegen(Uuid $wareId): Hinzufuegeergebnis
    {
        $positionen = $this->positionen();
        $enthalten = false;
        foreach ($positionen as $position) {
            $enthalten = $enthalten || $position->wareId->equals($wareId);
        }
        $ware = $this->wareRepository->findNachIds([$wareId])[$wareId->toRfc4122()] ?? null;

        $entscheidung = $this->regel->bewerte(ware: $ware, bereitsEnthalten: $enthalten, anzahl: \count($positionen));
        $entscheidung->wirfFallsAbgelehnt();

        if ($entscheidung === Entscheidung::BereitsVorhanden) {
            return Hinzufuegeergebnis::BereitsVorhanden;
        }

        \assert($ware !== null);
        $positionen[] = new UebernahmePosition(
            wareId: $wareId,
            preisSnapshot: $ware->getPreis(),
            hinzugefuegtAm: \DateTimeImmutable::createFromInterface($this->clock->now()),
        );
        $this->speichere($positionen);

        return Hinzufuegeergebnis::Neu;
    }

    /**
     * @return bool false, wenn die Ware nicht im Session-Warenkorb liegt
     */
    public function entfernen(Uuid $wareId): bool
    {
        $positionen = $this->positionen();
        $rest = array_values(array_filter(
            array: $positionen,
            callback: static fn (UebernahmePosition $p): bool => !$p->wareId->equals($wareId),
        ));
        if (\count($rest) === \count($positionen)) {
            return false;
        }

        $this->speichere($rest);

        return true;
    }

    /**
     * Entfernt die genannten Waren; andere Positionen bleiben.
     *
     * @param list<Uuid> $wareIds
     */
    public function entferneWaren(array $wareIds): void
    {
        $zuEntfernen = array_map(callback: static fn (Uuid $id): string => $id->toRfc4122(), array: $wareIds);
        $this->speichere(array_values(array_filter(
            array: $this->positionen(),
            callback: static fn (UebernahmePosition $p): bool => !\in_array(
                needle: $p->wareId->toRfc4122(),
                haystack: $zuEntfernen,
                strict: true,
            ),
        )));
    }

    public function leeren(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    public function anzeigen(): WarenkorbAnsicht
    {
        $positionen = $this->positionen();
        $waren = $this->wareRepository->findNachIds(array_map(
            callback: static fn (UebernahmePosition $p): Uuid => $p->wareId,
            array: $positionen,
        ));

        $eintraege = [];
        foreach ($positionen as $position) {
            $eintraege[] = [
                'positionId' => null,
                'wareId' => $position->wareId,
                'snapshot' => $position->preisSnapshot,
                'am' => $position->hinzugefuegtAm,
                'ware' => $waren[$position->wareId->toRfc4122()] ?? null,
            ];
        }

        return $this->ansichtBauer->baue(
            eintraege: $eintraege,
            jetzt: \DateTimeImmutable::createFromInterface($this->clock->now()),
            eigeneBestellungId: $this->gastBestellung->id(),
        );
    }

    /**
     * @return list<UebernahmePosition> in Reihenfolge des Hinzufügens; kaputte Einträge werden übersprungen
     */
    public function positionen(): array
    {
        $roh = $this->requestStack->getSession()->get(name: self::SESSION_KEY, default: []);
        if (!\is_array($roh)) {
            return [];
        }

        $positionen = [];
        foreach ($roh as $eintrag) {
            $position = $this->lese($eintrag);
            if ($position !== null && \count($positionen) < Warenkorb::MAX_POSITIONEN) {
                $positionen[] = $position;
            }
        }

        return $positionen;
    }

    private function lese(mixed $eintrag): ?UebernahmePosition
    {
        if (
            !\is_array($eintrag)
            || !\is_string($eintrag['wareId'] ?? null)
            || !Uuid::isValid($eintrag['wareId'])
            || !\is_int($eintrag['preisSnapshot'] ?? null)
            || !\is_string($eintrag['hinzugefuegtAm'] ?? null)
        ) {
            return null;
        }

        $am = \DateTimeImmutable::createFromFormat(format: \DATE_ATOM, datetime: $eintrag['hinzugefuegtAm']);
        if ($am === false) {
            return null;
        }

        return new UebernahmePosition(
            wareId: Uuid::fromString($eintrag['wareId']),
            preisSnapshot: $eintrag['preisSnapshot'],
            hinzugefuegtAm: $am,
        );
    }

    /**
     * @param list<UebernahmePosition> $positionen
     */
    private function speichere(array $positionen): void
    {
        $this->requestStack->getSession()->set(name: self::SESSION_KEY, value: array_map(
            callback: static fn (UebernahmePosition $p): array => [
                'wareId' => $p->wareId->toRfc4122(),
                'preisSnapshot' => $p->preisSnapshot,
                'hinzugefuegtAm' => $p->hinzugefuegtAm->format(\DATE_ATOM),
            ],
            array: $positionen,
        ));
    }
}
