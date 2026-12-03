<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use App\Article\ArticleCondition;
use App\Article\Maintenance\ArticleInput;
use App\Article\Maintenance\ProductAttributeValueInput;
use App\Entity\Article;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/** Body for articles. POST validates with group `create` (revision forbidden), PUT with `update` (revision required). */
final readonly class ArticleRequest
{
    public const string GROUP_CREATE = 'create';
    public const string GROUP_UPDATE = 'update';

    /**
     * @param list<ProductAttributeValueRequest> $attributeValues
     */
    public function __construct(
        #[Assert\NotBlank(message: 'Version fehlt')]
        #[Assert\Uuid(message: 'Version-ID ist keine gültige UUID')]
        #[SerializedName('versionId')]
        public string $productVersionId = '',
        #[Assert\NotBlank(message: 'Farbe fehlt')]
        #[Assert\Uuid(message: 'Farbe-ID ist keine gültige UUID')]
        #[SerializedName('farbeId')]
        public string $colorId = '',
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Zustand fehlt'),
            new Assert\Choice(callback: [ArticleCondition::class, 'values'], message: 'Zustand ist ungültig'),
        ])]
        #[SerializedName('zustand')]
        public string $condition = '',
        #[Assert\NotNull(message: 'Preis fehlt')]
        #[Assert\PositiveOrZero(message: 'Der Preis darf nicht negativ sein.')]
        #[Assert\LessThanOrEqual(
            value: Article::PRICE_MAX,
            message: 'Der Preis darf höchstens 1.000.000 € betragen.',
        )]
        #[SerializedName('preis')]
        public ?int $price = null,
        #[Assert\NotBlank(message: 'Beschreibung fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 5000, maxMessage: 'Beschreibung darf höchstens {{ limit }} Zeichen lang sein')]
        #[SerializedName('beschreibung')]
        public string $description = '',
        #[Assert\Valid]
        #[Assert\Unique(
            message: 'Die Eigenschaft ist doppelt angegeben.',
            normalizer: [ProductAttributeValueRequest::class, 'uniqueKey'],
            errorPath: 'productAttributeId',
        )]
        #[SerializedName('eigenschaftswerte')]
        public array $attributeValues = [],
        #[Assert\NotNull(message: 'revision fehlt', groups: [self::GROUP_UPDATE])]
        #[Assert\Positive(message: 'revision muss positiv sein', groups: [self::GROUP_UPDATE])]
        #[Assert\IsNull(message: 'revision beim Anlegen nicht erlaubt', groups: [self::GROUP_CREATE])]
        public ?int $revision = null,
    ) {
    }

    /** Call only after successful validation (price and value are then set). */
    public function toInput(): ArticleInput
    {
        \assert($this->price !== null);

        $values = [];
        foreach ($this->attributeValues as $entry) {
            \assert($entry->value !== null);
            $values[] = new ProductAttributeValueInput(
                productAttributeId: $entry->productAttributeId,
                value: $entry->value,
            );
        }

        return new ArticleInput(
            productVersionId: $this->productVersionId,
            colorId: $this->colorId,
            condition: ArticleCondition::from($this->condition),
            price: $this->price,
            description: $this->description,
            attributeValues: $values,
        );
    }
}
