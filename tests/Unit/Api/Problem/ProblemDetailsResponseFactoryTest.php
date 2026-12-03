<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Problem;

use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Api\Problem\ProblemType;
use App\Api\V1\Request\Admin\ArticleListFilterQuery;
use App\Api\V1\Request\Admin\ArticleRequest;
use App\Api\V1\Request\Admin\ProductAttributeValueRequest;
use App\Entity\Article;
use App\Entity\ProductAttributeValue;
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

    public function testViolationFieldsUseTheWireNamesOfTheRootObject(): void
    {
        $root = new ArticleRequest(attributeValues: [
            new ProductAttributeValueRequest(),
            new ProductAttributeValueRequest(),
        ]);
        $paths = [
            'productVersionId',
            'attributeValues[1].productAttributeId',
            'attributeValues[0].value',
            'revision',
            'unknown[2].x',
        ];
        $violations = new ConstraintViolationList(array_map(
            static fn (string $path): ConstraintViolation => new ConstraintViolation(
                'Fehler',
                'Fehler',
                [],
                $root,
                $path,
                null,
            ),
            $paths,
        ));

        $response = (new ProblemDetailsResponseFactory())->fromViolations($violations);

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(
            [
                'versionId',
                'eigenschaftswerte[1].eigenschaftId',
                'eigenschaftswerte[0].wert',
                'revision',
                'unknown[2].x',
            ],
            array_column($body['violations'], 'field'),
        );
    }

    public function testViolationFieldsOfQueryDtoRootUseTheGermanWireNames(): void
    {
        $root = new ArticleListFilterQuery();
        $violations = new ConstraintViolationList([
            new ConstraintViolation('Fehler', 'Fehler', [], $root, 'deleted', null),
            new ConstraintViolation('Fehler', 'Fehler', [], $root, 'sold', null),
        ]);

        $response = (new ProblemDetailsResponseFactory())->fromViolations($violations);

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['geloescht', 'verkauft'], array_column($body['violations'], 'field'));
    }

    /** Entity callbacks (`atPath`) and `errorPath` (UniqueEntity) reach the API via ValidatedPersister; entities have no SerializedName. */
    public function testViolationFieldsOfEntityRootsStayUnchanged(): void
    {
        $article = new \ReflectionClass(Article::class)->newInstanceWithoutConstructor();
        $value = new \ReflectionClass(ProductAttributeValue::class)->newInstanceWithoutConstructor();
        $violations = new ConstraintViolationList([
            new ConstraintViolation('Fehler', 'Fehler', [], $article, 'eigenschaftswerte', null),
            new ConstraintViolation('Fehler', 'Fehler', [], $article, 'soldAt', null),
            new ConstraintViolation('Fehler', 'Fehler', [], $value, 'wert', null),
        ]);

        $response = (new ProblemDetailsResponseFactory())->fromViolations($violations);

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['eigenschaftswerte', 'soldAt', 'wert'], array_column($body['violations'], 'field'));
    }

    public function testExtraAttributeWithoutRootTranslatesParentSegmentsOnlyAgainstPayload(): void
    {
        $payload = new ArticleRequest(attributeValues: [new ProductAttributeValueRequest()]);
        $violations = new ConstraintViolationList([
            new ConstraintViolation(
                'This attribute was not expected.',
                'This attribute was not expected.',
                [],
                null,
                'attributeValues[0].value',
                null,
            ),
        ]);

        $response = (new ProblemDetailsResponseFactory())->fromViolations($violations, $payload);

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('eigenschaftswerte[0].value', $body['violations'][0]['field']);
    }

    public function testViolationWithoutRootKeepsItsFieldName(): void
    {
        $violations = new ConstraintViolationList([
            new ConstraintViolation('Fehler', 'Fehler', [], null, 'warentypId', null),
        ]);

        $response = (new ProblemDetailsResponseFactory())->fromViolations($violations);

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('warentypId', $body['violations'][0]['field']);
    }

    public function testProblemTypeWithExtensionsRendersThemInBody(): void
    {
        $response = (new ProblemDetailsResponseFactory())->fromProblemType(
            ProblemType::ArticlesNotOrderable,
            extensions: ['waren' => [['wareId' => 'x', 'grund' => 'verkauft']]],
        );

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('/problems/waren-nicht-bestellbar', $body['type']);
        self::assertSame(409, $body['status']);
        self::assertSame([['wareId' => 'x', 'grund' => 'verkauft']], $body['waren']);
    }

    public function testNewProblemTypesAreConflicts(): void
    {
        self::assertSame('/problems/warenkorb-leer', ProblemType::CartEmpty->value);
        self::assertSame(409, ProblemType::CartEmpty->status());
        self::assertSame('/problems/bestellung-konflikt', ProblemType::OrderConflict->value);
        self::assertSame(409, ProblemType::OrderConflict->status());
    }

    public function testOrderConflictTitleIsNeutralForStartCompletionAndCancellation(): void
    {
        self::assertSame('Gleichzeitige Änderung der Bestellung', ProblemType::OrderConflict->title());
    }
}
