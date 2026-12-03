<?php

declare(strict_types=1);

namespace App\Web\Admin;

use App\Article\ArticleCondition;
use App\Article\Maintenance\ArticleInput;
use App\Article\Maintenance\ProductAttributeValueInput;
use App\Entity\Article;
use Symfony\Component\Validator\Constraints as Assert;

/** Form data for articles in the admin area (mutable because it is filled by the Form component). */
final class ArticleFormData
{
    #[Assert\NotBlank(message: 'Farbe fehlt')]
    public ?string $colorId = null;

    #[Assert\NotNull(message: 'Zustand fehlt')]
    public ?ArticleCondition $condition = null;

    /** Price in cents. */
    #[Assert\NotNull(message: 'Preis fehlt')]
    #[Assert\PositiveOrZero(message: 'Der Preis darf nicht negativ sein.')]
    #[Assert\LessThanOrEqual(value: Article::PRICE_MAX, message: 'Der Preis darf höchstens 1.000.000 € betragen.')]
    public ?int $price = null;

    #[Assert\NotBlank(message: 'Beschreibung fehlt', normalizer: 'trim')]
    #[Assert\Length(max: 5000, maxMessage: 'Beschreibung darf höchstens {{ limit }} Zeichen lang sein')]
    public string $description = '';

    /** @var array<string, int|string|null> attribute UUID => value */
    public array $attributeValues = [];

    public ?int $revision = null;

    public static function fromArticle(Article $article): self
    {
        $formData = new self();
        $formData->colorId = $article->getColor()->getId()->toRfc4122();
        $formData->condition = $article->getCondition();
        $formData->price = $article->getPrice();
        $formData->description = $article->getDescription();
        $formData->revision = $article->getRevision();
        foreach ($article->getAttributeValues() as $value) {
            $formData->attributeValues[$value->getProductAttribute()->getId()->toRfc4122()] = $value->getValue();
        }

        return $formData;
    }

    /** Call only after successful validation (color, condition and price are then set). */
    public function toInput(string $versionId): ArticleInput
    {
        \assert($this->colorId !== null && $this->condition !== null && $this->price !== null);

        $values = [];
        foreach ($this->attributeValues as $productAttributeId => $value) {
            $value = \is_string($value) ? trim($value) : $value;
            if ($value === null || $value === '') {
                continue;
            }
            $values[] = new ProductAttributeValueInput(productAttributeId: (string) $productAttributeId, value: $value);
        }

        return new ArticleInput(
            productVersionId: $versionId,
            colorId: $this->colorId,
            condition: $this->condition,
            price: $this->price,
            description: $this->description,
            attributeValues: $values,
        );
    }
}
