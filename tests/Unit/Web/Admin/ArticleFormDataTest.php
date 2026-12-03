<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Admin;

use App\Article\ArticleCondition;
use App\Web\Admin\ArticleFormData;
use PHPUnit\Framework\TestCase;

final class ArticleFormDataTest extends TestCase
{
    private const string E1 = '0198a000-0000-7000-8000-000000000001';
    private const string E2 = '0198a000-0000-7000-8000-000000000002';
    private const string E3 = '0198a000-0000-7000-8000-000000000003';
    private const string E4 = '0198a000-0000-7000-8000-000000000004';

    public function testToInputCopiesFieldsAndValuesInOrder(): void
    {
        $formData = new ArticleFormData();
        $formData->colorId = '0198a000-0000-7000-8000-0000000000f1';
        $formData->condition = ArticleCondition::VeryGood;
        $formData->price = 1999;
        $formData->description = 'Text';
        $formData->attributeValues = [self::E1 => 128, self::E2 => '  Schwarz  '];

        $input = $formData->toInput('0198a000-0000-7000-8000-0000000000a1');

        self::assertSame('0198a000-0000-7000-8000-0000000000a1', $input->productVersionId);
        self::assertSame('0198a000-0000-7000-8000-0000000000f1', $input->colorId);
        self::assertSame(ArticleCondition::VeryGood, $input->condition);
        self::assertSame(1999, $input->price);
        self::assertSame('Text', $input->description);
        self::assertCount(2, $input->attributeValues);
        self::assertSame(self::E1, $input->attributeValues[0]->productAttributeId);
        self::assertSame(128, $input->attributeValues[0]->value);
        self::assertSame(self::E2, $input->attributeValues[1]->productAttributeId);
        self::assertSame('Schwarz', $input->attributeValues[1]->value);
    }

    public function testToInputSkipsEmptyValuesButNotZero(): void
    {
        $formData = new ArticleFormData();
        $formData->colorId = 'f';
        $formData->condition = ArticleCondition::New;
        $formData->price = 0;
        $formData->description = 'x';
        $formData->attributeValues = [self::E1 => null, self::E2 => '', self::E3 => '   ', self::E4 => 0];

        $input = $formData->toInput('v');

        self::assertCount(1, $input->attributeValues);
        self::assertSame(self::E4, $input->attributeValues[0]->productAttributeId);
        self::assertSame(0, $input->attributeValues[0]->value);
    }
}
