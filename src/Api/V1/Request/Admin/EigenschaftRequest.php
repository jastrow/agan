<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use App\Ware\EigenschaftDatentyp;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body für Eigenschaften (POST und PUT).
 */
final readonly class EigenschaftRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Name fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 100, maxMessage: 'Name darf höchstens {{ limit }} Zeichen lang sein')]
        public string $name = '',
        #[Assert\NotBlank(message: 'Warentyp fehlt')]
        #[Assert\Uuid(message: 'Warentyp-ID ist keine gültige UUID')]
        public string $warentypId = '',
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Datentyp fehlt'),
            new Assert\Choice(
                callback: [EigenschaftDatentyp::class, 'values'],
                message: 'Datentyp muss text oder ganzzahl sein',
            ),
        ])]
        public string $datentyp = '',
        #[Assert\Length(max: 20, maxMessage: 'Einheit darf höchstens {{ limit }} Zeichen lang sein')]
        public ?string $einheit = null,
        public bool $pflicht = false,
    ) {
    }
}
