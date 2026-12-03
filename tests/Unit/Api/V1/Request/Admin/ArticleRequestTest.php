<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\V1\Request\Admin;

use App\Api\V1\Request\Admin\ArticleRequest;
use App\Api\V1\Request\Admin\ProductAttributeValueRequest;
use App\Article\ArticleCondition;
use App\Article\Maintenance\ProductAttributeValueInput;
use PHPUnit\Framework\TestCase;

final class ArticleRequestTest extends TestCase
{
    public function testToInputCopiesFieldsAndOrderOfAttributeValues(): void
    {
        $request = new ArticleRequest(
            productVersionId: '11111111-1111-4111-8111-111111111111',
            colorId: '22222222-2222-4222-8222-222222222222',
            condition: 'good',
            price: 1999,
            description: 'Text',
            attributeValues: [
                new ProductAttributeValueRequest('33333333-3333-4333-8333-333333333333', 16),
                new ProductAttributeValueRequest('44444444-4444-4444-8444-444444444444', 'Silber'),
            ],
            revision: 3,
        );

        $input = $request->toInput();

        self::assertSame('11111111-1111-4111-8111-111111111111', $input->productVersionId);
        self::assertSame('22222222-2222-4222-8222-222222222222', $input->colorId);
        self::assertSame(ArticleCondition::from('good'), $input->condition);
        self::assertSame(1999, $input->price);
        self::assertSame('Text', $input->description);
        self::assertEquals(
            [
                new ProductAttributeValueInput('33333333-3333-4333-8333-333333333333', 16),
                new ProductAttributeValueInput('44444444-4444-4444-8444-444444444444', 'Silber'),
            ],
            $input->attributeValues,
        );
    }
}
