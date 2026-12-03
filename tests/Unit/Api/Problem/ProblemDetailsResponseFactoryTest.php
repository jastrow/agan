<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\Problem;

use App\Api\Problem\ProblemDetailsResponseFactory;
use App\Api\Problem\ProblemType;
use App\Api\V1\Request\Admin\ArticleRequest;
use App\Api\V1\Request\Admin\ProductAttributeValueRequest;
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

    public function testViolationFieldIsThePropertyPath(): void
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
        self::assertSame($paths, array_column($body['violations'], 'field'));
    }

    public function testNestedExtraAttributeKeepsItsPath(): void
    {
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

        $response = (new ProblemDetailsResponseFactory())->fromViolations($violations);

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('attributeValues[0].value', $body['violations'][0]['field']);
        self::assertSame('Dieses Feld ist nicht erlaubt.', $body['violations'][0]['message']);
    }

    public function testProblemTypeWithExtensionsRendersThemInBody(): void
    {
        $response = (new ProblemDetailsResponseFactory())->fromProblemType(
            ProblemType::ArticlesNotOrderable,
            extensions: ['articles' => [['articleId' => 'x', 'reason' => 'sold']]],
        );

        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('/problems/articles-not-orderable', $body['type']);
        self::assertSame(409, $body['status']);
        self::assertSame([['articleId' => 'x', 'reason' => 'sold']], $body['articles']);
    }

    public function testNewProblemTypesAreConflicts(): void
    {
        self::assertSame('/problems/cart-empty', ProblemType::CartEmpty->value);
        self::assertSame(409, ProblemType::CartEmpty->status());
        self::assertSame('/problems/order-conflict', ProblemType::OrderConflict->value);
        self::assertSame(409, ProblemType::OrderConflict->status());
    }

    public function testOrderConflictTitleIsNeutralForStartCompletionAndCancellation(): void
    {
        self::assertSame('Gleichzeitige Änderung der Bestellung', ProblemType::OrderConflict->title());
    }
}
