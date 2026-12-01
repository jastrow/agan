<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Customer;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Web\Customer\ProfilFormular;
use PHPUnit\Framework\TestCase;

final class ProfilFormularTest extends TestCase
{
    public function testAusCustomerBelegtFelderVor(): void
    {
        $formular = ProfilFormular::ausCustomer($this->customer());

        self::assertSame(Salutation::Frau, $formular->salutation);
        self::assertSame('Erika', $formular->firstName);
        self::assertSame('Muster', $formular->lastName);
        self::assertSame('1990-05-17', $formular->birthday);
    }

    public function testZuEingabeEnthaeltProfilfelderOhneEmailUndPasswort(): void
    {
        $formular = ProfilFormular::ausCustomer($this->customer());
        $formular->firstName = 'Anna';

        $eingabe = $formular->zuEingabe();

        self::assertSame(Salutation::Frau, $eingabe->salutation);
        self::assertSame('Anna', $eingabe->firstName);
        self::assertSame('Muster', $eingabe->lastName);
        self::assertSame('1990-05-17', $eingabe->birthday?->format('Y-m-d'));
        self::assertNull($eingabe->email);
        self::assertNull($eingabe->currentPassword);
    }

    private function customer(): Customer
    {
        return new Customer(
            email: 'erika@example.com',
            passwordHash: 'x',
            salutation: Salutation::Frau,
            firstName: 'Erika',
            lastName: 'Muster',
            birthday: new \DateTimeImmutable('1990-05-17'),
        );
    }
}
