<?php

declare(strict_types=1);

namespace App\Article;

use App\Entity\Color;
use App\Entity\Manufacturer;
use App\Entity\ProductAttribute;
use App\Entity\ProductModel;
use App\Entity\ProductType;
use App\Entity\ProductVersion;
use App\Entity\SoftDeletable;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/** New records must not reference soft-deleted master data. */
final class MasterDataDeleted extends \DomainException
{
    public const string MESSAGE = 'Unbekannt oder gelöscht.';

    /**
     * Wire field name per master data class (API field `<name>Id`).
     *
     * @var array<class-string<SoftDeletable>, string>
     */
    private const array WIRE_FIELDS = [
        ProductType::class => 'productTypeId',
        Manufacturer::class => 'manufacturerId',
        ProductModel::class => 'productModelId',
        ProductVersion::class => 'productVersionId',
        Color::class => 'colorId',
        ProductAttribute::class => 'productAttributeId',
    ];

    public function __construct(public readonly SoftDeletable $reference)
    {
        parent::__construct(\sprintf('%s ist gelöscht und kann nicht referenziert werden.', $reference::class));
    }

    public static function assertNoneDeleted(SoftDeletable ...$references): void
    {
        foreach ($references as $reference) {
            if ($reference->isDeleted()) {
                throw new self($reference);
            }
        }
    }

    /** Field error on the request field of the referenced master data (e.g. `colorId`), fallback for race conditions. */
    public function violations(): ConstraintViolationListInterface
    {
        $field = self::WIRE_FIELDS[$this->reference::class] ?? throw new \LogicException(
            \sprintf('Kein Feldname für %s hinterlegt.', $this->reference::class),
        );

        return new ConstraintViolationList([
            new ConstraintViolation(
                message: self::MESSAGE,
                messageTemplate: self::MESSAGE,
                parameters: [],
                root: null,
                propertyPath: $field,
                invalidValue: null,
            ),
        ]);
    }
}
