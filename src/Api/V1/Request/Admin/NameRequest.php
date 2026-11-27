<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body für Stammdaten, die nur aus einem Namen bestehen (POST und PUT).
 */
final readonly class NameRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'Name darf höchstens {{ limit }} Zeichen lang sein')]
        public string $name = '',
    ) {
    }
}
