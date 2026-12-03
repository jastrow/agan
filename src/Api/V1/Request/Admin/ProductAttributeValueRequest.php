<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use App\Article\ProductAttributeDataType;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** A product attribute value in the body of an article: attribute UUID and value (number or text). */
final readonly class ProductAttributeValueRequest
{
    private const int TEXT_MAX = 255;

    public function __construct(
        #[Assert\NotBlank(message: 'Eigenschaft fehlt')]
        #[Assert\Uuid(message: 'Eigenschaft-ID ist keine gültige UUID')]
        #[SerializedName('eigenschaftId')]
        public string $productAttributeId = '',
        #[Assert\NotNull(message: 'Wert fehlt')]
        #[SerializedName('wert')]
        public int|string|null $value = null,
    ) {
    }

    /** Normalizer for Assert\Unique: same attribute (case of the UUID does not matter). */
    public static function uniqueKey(self $value): string
    {
        return strtolower($value->productAttributeId);
    }

    #[Assert\Callback]
    public function validateValue(ExecutionContextInterface $context): void
    {
        $outOfRange = \is_int($this->value)
            && (
                $this->value < ProductAttributeDataType::INTEGER_MIN
                || $this->value > ProductAttributeDataType::INTEGER_MAX
            );
        if ($outOfRange) {
            $context->buildViolation('Der Wert muss eine 32-Bit-Ganzzahl sein.')->atPath('value')->addViolation();
        }

        if (\is_string($this->value) && trim($this->value) === '') {
            $context->buildViolation('Der Wert darf nicht leer sein.')->atPath('value')->addViolation();
        }

        if (\is_string($this->value) && mb_strlen($this->value) > self::TEXT_MAX) {
            $context->buildViolation('Der Wert darf höchstens 255 Zeichen lang sein.')
                ->atPath('value')
                ->addViolation();
        }
    }
}
