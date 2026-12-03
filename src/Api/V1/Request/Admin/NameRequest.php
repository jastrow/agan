<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/** Body for master data that consists of a name only (POST and PUT). */
final readonly class NameRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'Name darf höchstens {{ limit }} Zeichen lang sein')]
        public string $name = '',
    ) {
    }
}
