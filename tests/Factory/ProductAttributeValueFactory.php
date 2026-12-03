<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Article;
use App\Entity\ProductAttribute;
use App\Entity\ProductAttributeValue;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates a product attribute value via Article::setAttributeValue (the only business path).
 * Without an argument a text attribute of the article's product type is created.
 *
 * @extends PersistentObjectFactory<ProductAttributeValue>
 */
final class ProductAttributeValueFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ProductAttributeValue::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'article' => ArticleFactory::new(),
            'productAttribute' => null,
            'wert' => self::faker()->word(),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): ProductAttributeValue {
            $article = $attributes['article'];
            $productAttribute = $attributes['productAttribute'];
            $value = $attributes['wert'];
            \assert($article instanceof Article);
            \assert($productAttribute === null || $productAttribute instanceof ProductAttribute);
            \assert(\is_int($value) || \is_string($value));
            $productAttribute ??= ProductAttributeFactory::createOne(['productType' => $article->getProductType()]);

            $article->setAttributeValue($productAttribute, $value, $article->getUpdatedAt());
            $created = $article->getAttributeValues()->filter(
                static fn (ProductAttributeValue $w): bool => $w->getProductAttribute() === $productAttribute,
            )->first();

            return $created instanceof ProductAttributeValue
                ? $created
                : throw new \LogicException('Wert nicht erzeugt.');
        });
    }
}
