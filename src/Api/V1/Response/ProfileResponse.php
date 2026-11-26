<?php

declare(strict_types=1);

namespace App\Api\V1\Response;

use App\Entity\Customer;
use OpenApi\Attributes as OA;

/**
 * Öffentliches Profil eines Customers; enthält bewusst kein Passwort-Feld.
 */
// pendingEmail ist immer enthalten (null ohne offene E-Mail-Änderung); nelmio wertet nullable sonst als optional.
#[OA\Schema(required: ['pendingEmail'])]
final readonly class ProfileResponse
{
    private const string DATE_FORMAT = 'Y-m-d';

    public function __construct(
        public string $id,
        public string $email,
        public ?string $pendingEmail,
        public string $salutation,
        public string $firstName,
        public string $lastName,
        public string $birthday,
    ) {
    }

    public static function fromCustomer(Customer $customer): self
    {
        return new self(
            id: $customer->getId()->toRfc4122(),
            email: $customer->getEmail(),
            pendingEmail: $customer->getPendingEmail(),
            salutation: $customer->getSalutation()->value,
            firstName: $customer->getFirstName(),
            lastName: $customer->getLastName(),
            birthday: $customer->getBirthday()->format(self::DATE_FORMAT),
        );
    }
}
