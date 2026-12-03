<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Cart;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** Article that is put into the cart. Default '' instead of null: missing field → NotBlank. */
final readonly class AddCartItemRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Ware fehlt')]
        #[Assert\Uuid(message: 'Ware-ID ist keine gültige UUID')]
        #[SerializedName('wareId')]
        public string $articleId = '',
    ) {
    }

    public function articleId(): Uuid
    {
        return Uuid::fromString($this->articleId);
    }
}
