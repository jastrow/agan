<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body für Versionen (POST und PUT).
 */
final readonly class VersionRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'Name darf höchstens {{ limit }} Zeichen lang sein')]
        public string $name = '',
        #[Assert\NotBlank(message: 'Modell fehlt')]
        #[Assert\Uuid(message: 'Modell-ID ist keine gültige UUID')]
        public string $modellId = '',
    ) {
    }
}
