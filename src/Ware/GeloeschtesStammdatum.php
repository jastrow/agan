<?php

declare(strict_types=1);

namespace App\Ware;

use App\Entity\Loeschbar;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Neue Datensätze dürfen nicht auf soft-gelöschte Stammdaten verweisen.
 */
final class GeloeschtesStammdatum extends \DomainException
{
    public const string MELDUNG = 'Unbekannt oder gelöscht.';

    public function __construct(public readonly Loeschbar $referenz)
    {
        parent::__construct(\sprintf('%s ist gelöscht und kann nicht referenziert werden.', $referenz::class));
    }

    public static function ausschliessen(Loeschbar ...$referenzen): void
    {
        foreach ($referenzen as $referenz) {
            if ($referenz->isGeloescht()) {
                throw new self($referenz);
            }
        }
    }

    /**
     * Feldfehler am Request-Feld `<kurzname>Id` (z. B. `farbeId`), Fallback für Race Conditions.
     */
    public function violations(): ConstraintViolationListInterface
    {
        $kurzname = (new \ReflectionClass($this->referenz))->getShortName();

        return new ConstraintViolationList([
            new ConstraintViolation(
                message: self::MELDUNG,
                messageTemplate: self::MELDUNG,
                parameters: [],
                root: null,
                propertyPath: lcfirst($kurzname) . 'Id',
                invalidValue: null,
            ),
        ]);
    }
}
