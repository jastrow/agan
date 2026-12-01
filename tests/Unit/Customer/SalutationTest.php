<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer;

use App\Customer\Salutation;
use PHPUnit\Framework\TestCase;

final class SalutationTest extends TestCase
{
    public function testBezeichnungIstDeutscherText(): void
    {
        self::assertSame('Herr', Salutation::Herr->bezeichnung());
        self::assertSame('Frau', Salutation::Frau->bezeichnung());
        self::assertSame('Divers', Salutation::Divers->bezeichnung());
    }
}
