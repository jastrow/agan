<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/** Body for models (POST and PUT). */
final readonly class ProductModelRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'Name darf höchstens {{ limit }} Zeichen lang sein')]
        public string $name = '',
        #[Assert\NotBlank(message: 'Hersteller fehlt')]
        #[Assert\Uuid(message: 'Hersteller-ID ist keine gültige UUID')]
        #[SerializedName('herstellerId')]
        public string $manufacturerId = '',
        #[Assert\NotBlank(message: 'Warentyp fehlt')]
        #[Assert\Uuid(message: 'Warentyp-ID ist keine gültige UUID')]
        #[SerializedName('warentypId')]
        public string $productTypeId = '',
    ) {
    }
}
