<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Problem;

use App\Api\Problem\Feldfehler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class FeldfehlerTest extends TestCase
{
    public function testWerfenFallsVorhandenWirftNichtOhneFehler(): void
    {
        (new Feldfehler())->werfenFallsVorhanden();

        $this->addToAssertionCount(1);
    }

    public function testWerfenFallsVorhandenMeldetAlleFehlerGemeinsam(): void
    {
        $fehler = new Feldfehler();
        $fehler->hinzufuegen('farbeId', 'Unbekannt oder gelöscht.');
        $fehler->hinzufuegen('versionId', 'Unbekannt oder gelöscht.');

        try {
            $fehler->werfenFallsVorhanden();
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertCount(2, $exception->getViolations());
            self::assertSame('farbeId', $exception->getViolations()->get(0)->getPropertyPath());
            self::assertSame('versionId', $exception->getViolations()->get(1)->getPropertyPath());
        }
    }
}
