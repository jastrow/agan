<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Customer;

use App\Web\Customer\EmailAendernFormular;
use PHPUnit\Framework\TestCase;

final class EmailAendernFormularTest extends TestCase
{
    public function testZuEingabeEnthaeltNurEmailUndAktuellesPasswort(): void
    {
        $formular = new EmailAendernFormular();
        $formular->email = 'neu@example.com';
        $formular->currentPassword = 'geheim';

        $eingabe = $formular->zuEingabe();

        self::assertSame('neu@example.com', $eingabe->email);
        self::assertSame('geheim', $eingabe->currentPassword);
        self::assertNull($eingabe->salutation);
        self::assertNull($eingabe->firstName);
        self::assertNull($eingabe->lastName);
        self::assertNull($eingabe->birthday);
    }
}
