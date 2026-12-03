<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Customer;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Web\Customer\ProfileFormData;
use PHPUnit\Framework\TestCase;

final class ProfileFormDataTest extends TestCase
{
    public function testFromCustomerPrefillsFields(): void
    {
        $formData = ProfileFormData::fromCustomer($this->customer());

        self::assertSame(Salutation::Ms, $formData->salutation);
        self::assertSame('Erika', $formData->firstName);
        self::assertSame('Muster', $formData->lastName);
        self::assertSame('1990-05-17', $formData->birthday);
    }

    public function testToInputContainsProfileFieldsWithoutEmailAndPassword(): void
    {
        $formData = ProfileFormData::fromCustomer($this->customer());
        $formData->firstName = 'Anna';

        $input = $formData->toInput();

        self::assertSame(Salutation::Ms, $input->salutation);
        self::assertSame('Anna', $input->firstName);
        self::assertSame('Muster', $input->lastName);
        self::assertSame('1990-05-17', $input->birthday?->format('Y-m-d'));
        self::assertNull($input->email);
        self::assertNull($input->currentPassword);
    }

    private function customer(): Customer
    {
        return new Customer(
            email: 'erika@example.com',
            passwordHash: 'x',
            salutation: Salutation::Ms,
            firstName: 'Erika',
            lastName: 'Muster',
            birthday: new \DateTimeImmutable('1990-05-17'),
        );
    }
}
