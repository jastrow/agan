<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use App\Article\ProductAttributeDataType;
use Symfony\Component\Validator\Constraints as Assert;

/** Body for product attributes (POST and PUT). */
final readonly class ProductAttributeRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'Name darf höchstens {{ limit }} Zeichen lang sein')]
        public string $name = '',
        #[Assert\NotBlank(message: 'Warentyp fehlt')]
        #[Assert\Uuid(message: 'Warentyp-ID ist keine gültige UUID')]
        public string $productTypeId = '',
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Datentyp fehlt'),
            new Assert\Choice(
                callback: [ProductAttributeDataType::class, 'values'],
                message: 'Datentyp muss text oder integer sein',
            ),
        ])]
        public string $dataType = '',
        #[Assert\Length(max: 20, maxMessage: 'Einheit darf höchstens {{ limit }} Zeichen lang sein')]
        public ?string $unit = null,
        public bool $required = false,
    ) {
    }
}
