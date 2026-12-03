<?php

declare(strict_types=1);

namespace App\Tests\Unit\Customer;

use App\Customer\Salutation;
use PHPUnit\Framework\TestCase;

final class SalutationTest extends TestCase
{
    public function testLabelIsGermanText(): void
    {
        self::assertSame('Herr', Salutation::Mr->label());
        self::assertSame('Frau', Salutation::Ms->label());
        self::assertSame('Divers', Salutation::Diverse->label());
    }
}
