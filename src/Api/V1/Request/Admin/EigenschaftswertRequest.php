<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use App\Ware\EigenschaftDatentyp;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Ein Eigenschaftswert im Body einer Ware: Eigenschaft-UUID und Wert (Zahl oder Text).
 */
final readonly class EigenschaftswertRequest
{
    private const int TEXT_MAX = 255;

    public function __construct(
        #[Assert\NotBlank(message: 'Eigenschaft fehlt')]
        #[Assert\Uuid(message: 'Eigenschaft-ID ist keine gültige UUID')]
        public string $eigenschaftId = '',
        #[Assert\NotNull(message: 'Wert fehlt')]
        public int|string|null $wert = null,
    ) {
    }

    /**
     * Normalizer für Assert\Unique: gleiche Eigenschaft (Groß-/Kleinschreibung der UUID egal).
     */
    public static function schluessel(self $wert): string
    {
        return strtolower($wert->eigenschaftId);
    }

    #[Assert\Callback]
    public function pruefeWert(ExecutionContextInterface $context): void
    {
        $ausserhalb = \is_int($this->wert)
            && ($this->wert < EigenschaftDatentyp::GANZZAHL_MIN || $this->wert > EigenschaftDatentyp::GANZZAHL_MAX);
        if ($ausserhalb) {
            $context->buildViolation('Der Wert muss eine 32-Bit-Ganzzahl sein.')->atPath('wert')->addViolation();
        }

        if (\is_string($this->wert) && trim($this->wert) === '') {
            $context->buildViolation('Der Wert darf nicht leer sein.')->atPath('wert')->addViolation();
        }

        if (\is_string($this->wert) && mb_strlen($this->wert) > self::TEXT_MAX) {
            $context->buildViolation('Der Wert darf höchstens 255 Zeichen lang sein.')
                ->atPath('wert')
                ->addViolation();
        }
    }
}
