<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Problem;

use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Api\Problem\ProblemType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

final class ProblemDetailsResponseFactoryTest extends TestCase
{
    public function testExtraAttributeViolationGetsGermanMessage(): void
    {
        $violations = new ConstraintViolationList([
            new ConstraintViolation(
                'This attribute was not expected.',
                'This attribute was not expected.',
                [],
                null,
                'locked',
                null,
            ),
        ]);

        $response = (new ProblemDetailsResponseFactory())->fromViolations($violations);

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame([['field' => 'locked', 'message' => 'Dieses Feld ist nicht erlaubt.']], $body['violations']);
    }

    public function testProblemTypeMitErweiterungenGibtDieseImKoerperAus(): void
    {
        $response = (new ProblemDetailsResponseFactory())->fromProblemType(
            ProblemType::WarenNichtBestellbar,
            extensions: ['waren' => [['wareId' => 'x', 'grund' => 'verkauft']]],
        );

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('/problems/waren-nicht-bestellbar', $body['type']);
        self::assertSame(409, $body['status']);
        self::assertSame([['wareId' => 'x', 'grund' => 'verkauft']], $body['waren']);
    }

    public function testNeueProblemTypesSindKonflikte(): void
    {
        self::assertSame('/problems/warenkorb-leer', ProblemType::WarenkorbLeer->value);
        self::assertSame(409, ProblemType::WarenkorbLeer->status());
        self::assertSame('/problems/bestellung-konflikt', ProblemType::BestellungKonflikt->value);
        self::assertSame(409, ProblemType::BestellungKonflikt->status());
    }

    public function testBestellungKonfliktTitelIstNeutralFuerStartAbschlussUndAbbruch(): void
    {
        self::assertSame('Gleichzeitige Änderung der Bestellung', ProblemType::BestellungKonflikt->title());
    }
}
