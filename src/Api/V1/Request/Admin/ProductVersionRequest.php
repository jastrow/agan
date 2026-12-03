<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/** Body for versions (POST and PUT). */
final readonly class ProductVersionRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'Name darf höchstens {{ limit }} Zeichen lang sein')]
        public string $name = '',
        #[Assert\NotBlank(message: 'Modell fehlt')]
        #[Assert\Uuid(message: 'Modell-ID ist keine gültige UUID')]
        #[SerializedName('modellId')]
        public string $productModelId = '',
    ) {
    }
}
