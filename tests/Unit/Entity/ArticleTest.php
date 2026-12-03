<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Article\ArticleCondition;
use App\Article\MasterDataDeleted;
use App\Article\ProductAttributeDataType;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\Order;
use App\Entity\ProductAttribute;
use App\Entity\ProductAttributeValue;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArticleTest extends TestCase
{
    private const string T0 = '2026-03-01 12:00:00';
    private const string T1 = '2026-03-02 08:30:00';

    public function testNewArticleSetsListedAtAndDefaults(): void
    {
        $article = $this->article();

        self::assertEquals(new \DateTimeImmutable(self::T0), $article->getListedAt());
        self::assertEquals(new \DateTimeImmutable(self::T0), $article->getUpdatedAt());
        self::assertFalse($article->isReserved(new \DateTimeImmutable(self::T0)));
        self::assertFalse($article->isSold());
        self::assertNull($article->getSoldAt());
        self::assertNull($article->getOrder());
        self::assertNull($article->getReservedUntil());
        self::assertNull($article->getReservedBy());
        self::assertFalse($article->isDeleted());
        self::assertCount(0, $article->getAttributeValues());
    }

    public function testDerivesModelManufacturerProductTypeViaVersion(): void
    {
        $manufacturer = new Manufacturer('Apple');
        $productType = new ProductType('Smartphone');
        $productModel = new ProductModel($manufacturer, $productType, 'iPhone 13');
        $article = $this->article(new ProductVersion($productModel, 'pro max'));

        self::assertSame($productModel, $article->getProductModel());
        self::assertSame($manufacturer, $article->getManufacturer());
        self::assertSame($productType, $article->getProductType());
    }

    public function testSetAttributeValueUpdatesExistingValue(): void
    {
        $article = $this->article();
        $productAttribute = new ProductAttribute(
            $article->getProductType(),
            'Speicher',
            ProductAttributeDataType::Integer,
            'GB',
        );
        $article->setAttributeValue($productAttribute, 128, new \DateTimeImmutable(self::T0));
        $first = $article->getAttributeValues()->first();
        self::assertInstanceOf(ProductAttributeValue::class, $first);

        $article->setAttributeValue($productAttribute, 256, new \DateTimeImmutable(self::T1));

        self::assertCount(1, $article->getAttributeValues());
        self::assertSame($first, $article->getAttributeValues()->first());
        self::assertSame(256, $first->getValue());
        self::assertEquals(new \DateTimeImmutable(self::T1), $article->getUpdatedAt());

        $article->removeAttributeValue($productAttribute, new \DateTimeImmutable('2026-03-03'));
        self::assertCount(0, $article->getAttributeValues());
        self::assertEquals(new \DateTimeImmutable('2026-03-03'), $article->getUpdatedAt());
    }

    public function testUpdateUpdatesUpdatedAt(): void
    {
        $article = $this->article();
        $productVersion = new ProductVersion($article->getProductModel(), 'neu');
        $color = new Color('Rot');

        $article->update(
            $productVersion,
            $color,
            ArticleCondition::Defective,
            0,
            'Neu beschrieben',
            new \DateTimeImmutable(self::T1),
        );

        self::assertSame($productVersion, $article->getProductVersion());
        self::assertSame($color, $article->getColor());
        self::assertSame(ArticleCondition::Defective, $article->getCondition());
        self::assertSame(0, $article->getPrice());
        self::assertSame('Neu beschrieben', $article->getDescription());
        self::assertEquals(new \DateTimeImmutable(self::T1), $article->getUpdatedAt());
        self::assertEquals(new \DateTimeImmutable(self::T0), $article->getListedAt());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function deletedReferences(): iterable
    {
        foreach (['Manufacturer', 'ProductType', 'ProductModel', 'ProductVersion', 'Color'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('deletedReferences')]
    public function testNewArticleWithDeletedMasterDataThrows(string $deletedName): void
    {
        $manufacturer = new Manufacturer('Apple');
        $productType = new ProductType('Smartphone');
        $productModel = new ProductModel($manufacturer, $productType, 'iPhone');
        $productVersion = new ProductVersion($productModel, '13');
        $color = new Color('Schwarz');
        $reference = match ($deletedName) {
            'Manufacturer' => $manufacturer,
            'ProductType' => $productType,
            'ProductModel' => $productModel,
            'ProductVersion' => $productVersion,
            default => $color,
        };
        $reference->markDeleted(new \DateTimeImmutable(self::T0));

        $this->expectException(MasterDataDeleted::class);
        new Article($productVersion, $color, ArticleCondition::Good, 10, 'Text', new \DateTimeImmutable(self::T0));
    }

    public function testAttributeValueWithDeletedAttributeThrows(): void
    {
        $article = $this->article();
        $productAttribute = new ProductAttribute(
            $article->getProductType(),
            'Speicher',
            ProductAttributeDataType::Integer,
        );
        $productAttribute->markDeleted(new \DateTimeImmutable(self::T0));

        $this->expectException(MasterDataDeleted::class);
        $article->setAttributeValue($productAttribute, 128, new \DateTimeImmutable(self::T1));
    }

    public function testUpdateWithUnchangedDeletedVersionIsAllowed(): void
    {
        $article = $this->article();
        $article->getProductVersion()->markDeleted(new \DateTimeImmutable(self::T0));
        $article->getColor()->markDeleted(new \DateTimeImmutable(self::T0));

        $now = new \DateTimeImmutable(self::T1);
        $article->update(
            $article->getProductVersion(),
            $article->getColor(),
            ArticleCondition::Good,
            55,
            'Geändert',
            $now,
        );

        self::assertSame(55, $article->getPrice());
        self::assertEquals(new \DateTimeImmutable(self::T1), $article->getUpdatedAt());

        $deleted = new Color('Alt');
        $deleted->markDeleted(new \DateTimeImmutable(self::T0));
        $this->expectException(MasterDataDeleted::class);
        $article->update(
            $article->getProductVersion(),
            $deleted,
            ArticleCondition::Good,
            55,
            'x',
            new \DateTimeImmutable(self::T1),
        );
    }

    public function testMarkSoldSetsSoldSoldAtAndOrder(): void
    {
        $article = $this->article();
        $order = $this->order();
        $at = new \DateTimeImmutable(self::T1);

        $article->markSold($order, $at);

        self::assertTrue($article->isSold());
        self::assertEquals($at, $article->getSoldAt());
        self::assertSame($order, $article->getOrder());
        self::assertEquals(new \DateTimeImmutable(self::T0), $article->getUpdatedAt());
    }

    public function testMarkSoldRemovesReservation(): void
    {
        $article = $this->article();
        $order = $this->order();
        $article->reserve($order, new \DateTimeImmutable('2026-03-01 13:00:00'));

        $article->markSold($order, new \DateTimeImmutable(self::T1));

        self::assertNull($article->getReservedUntil());
        self::assertNull($article->getReservedBy());
    }

    public function testMarkSoldOnSoldArticleThrows(): void
    {
        $article = $this->article();
        $article->markSold($this->order(), new \DateTimeImmutable(self::T1));

        $this->expectException(\LogicException::class);
        $article->markSold($this->order(), new \DateTimeImmutable(self::T1));
    }

    public function testReserveSetsReservedUntilAndReservedBy(): void
    {
        $article = $this->article();
        $order = $this->order();
        $until = new \DateTimeImmutable('2026-03-01 13:00:00');

        $article->reserve($order, $until);

        self::assertEquals($until, $article->getReservedUntil());
        self::assertSame($order, $article->getReservedBy());
        self::assertFalse($article->isSold());
        self::assertTrue($article->isReserved(new \DateTimeImmutable('2026-03-01 12:30:00')));
        self::assertSame($order, $article->getActiveReservationOrder(new \DateTimeImmutable('2026-03-01 12:30:00')));
    }

    public function testExpiredReservationCountsAsFreeBoundaryIsFree(): void
    {
        $article = $this->article();
        $article->reserve($this->order(), new \DateTimeImmutable('2026-03-01 13:00:00'));

        self::assertTrue($article->isReserved(new \DateTimeImmutable('2026-03-01 12:59:59')));
        self::assertFalse($article->isReserved(new \DateTimeImmutable('2026-03-01 13:00:00')));
        self::assertNull($article->getActiveReservationOrder(new \DateTimeImmutable('2026-03-01 13:00:00')));
        self::assertFalse($article->isReserved(new \DateTimeImmutable('2026-03-01 13:00:01')));
    }

    public function testReleaseByOwnOrderLiftsReservation(): void
    {
        $article = $this->article();
        $order = $this->order();
        $article->reserve($order, new \DateTimeImmutable('2026-03-01 13:00:00'));

        $article->release($order);

        self::assertNull($article->getReservedBy());
        self::assertNull($article->getReservedUntil());
    }

    public function testReleaseByOtherOrderHasNoEffect(): void
    {
        $article = $this->article();
        $order = $this->order();
        $until = new \DateTimeImmutable('2026-03-01 13:00:00');
        $article->reserve($order, $until);

        $article->release($this->order());

        self::assertSame($order, $article->getReservedBy());
        self::assertEquals($until, $article->getReservedUntil());
    }

    public function testReplaceAttributeValuesUpdatesExistingValueInsteadOfReplacing(): void
    {
        $article = $this->article();
        $productAttribute = new ProductAttribute(
            $article->getProductType(),
            'Speicher',
            ProductAttributeDataType::Integer,
            'GB',
        );
        $article->setAttributeValue($productAttribute, 128, new \DateTimeImmutable(self::T0));
        $before = $article->getAttributeValues()->first();

        $article->replaceAttributeValues([[$productAttribute, 256]], new \DateTimeImmutable(self::T1));

        self::assertCount(1, $article->getAttributeValues());
        $after = $article->getAttributeValues()->first();
        self::assertSame($before, $after);
        self::assertInstanceOf(ProductAttributeValue::class, $after);
        self::assertSame(256, $after->getValue());
    }

    public function testReplaceAttributeValuesRemovesMissingAndAddsNew(): void
    {
        $article = $this->article();
        $old = new ProductAttribute($article->getProductType(), 'Alt', ProductAttributeDataType::Text);
        $new = new ProductAttribute($article->getProductType(), 'Neu', ProductAttributeDataType::Text);
        $article->setAttributeValue($old, 'a', new \DateTimeImmutable(self::T0));

        $article->replaceAttributeValues([[$new, 'n']], new \DateTimeImmutable(self::T1));

        self::assertCount(1, $article->getAttributeValues());
        $value = $article->getAttributeValues()->first();
        self::assertInstanceOf(ProductAttributeValue::class, $value);
        self::assertSame($new, $value->getProductAttribute());
    }

    public function testReplaceAttributeValuesSetsUpdatedAt(): void
    {
        $article = $this->article();

        $article->replaceAttributeValues([], new \DateTimeImmutable(self::T1));

        self::assertEquals(new \DateTimeImmutable(self::T1), $article->getUpdatedAt());
    }

    public function testGetOrderIdReturnsUuid(): void
    {
        $article = $this->article();
        self::assertNull($article->getOrderId());

        $order = $this->order();
        $article->markSold($order, new \DateTimeImmutable(self::T1));

        self::assertEquals($order->getId(), $article->getOrderId());
    }

    private function order(): Order
    {
        return new Order(null, new \DateTimeImmutable(self::T0));
    }

    public function testAttributeValuesByNameSortsByNameAndId(): void
    {
        $article = $this->article();
        $zeta = new ProductAttribute($article->getProductType(), 'Zeta', ProductAttributeDataType::Text);
        $sameA = new ProductAttribute($article->getProductType(), 'Alpha', ProductAttributeDataType::Text);
        $sameB = new ProductAttribute($article->getProductType(), 'Alpha', ProductAttributeDataType::Text);
        foreach ([$zeta, $sameA, $sameB] as $productAttribute) {
            $article->setAttributeValue($productAttribute, 'x', new \DateTimeImmutable(self::T0));
        }

        $expected = [$sameA, $sameB];
        usort(
            $expected,
            static fn (
                ProductAttribute $a,
                ProductAttribute $b,
            ): int => $a->getId()->toRfc4122() <=> $b->getId()->toRfc4122(),
        );
        $expected[] = $zeta;

        $ids = array_map(
            static fn (ProductAttributeValue $w): string => $w->getProductAttribute()->getId()->toRfc4122(),
            $article->attributeValuesByName(),
        );

        self::assertSame(
            array_map(static fn (ProductAttribute $e): string => $e->getId()->toRfc4122(), $expected),
            $ids,
        );
    }

    private function article(?ProductVersion $productVersion = null): Article
    {
        $productVersion ??= new ProductVersion(
            new ProductModel(new Manufacturer('Apple'), new ProductType('Smartphone'), 'iPhone'),
            '13',
        );

        return new Article(
            $productVersion,
            new Color('Schwarz'),
            ArticleCondition::Good,
            1000,
            'Beschreibung',
            new \DateTimeImmutable(self::T0),
        );
    }
}
