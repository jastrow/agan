<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Customer;

use App\Web\Customer\ChangeEmailFormData;
use PHPUnit\Framework\TestCase;

final class ChangeEmailFormDataTest extends TestCase
{
    public function testToInputContainsOnlyEmailAndCurrentPassword(): void
    {
        $formData = new ChangeEmailFormData();
        $formData->email = 'neu@example.com';
        $formData->currentPassword = 'geheim';

        $input = $formData->toInput();

        self::assertSame('neu@example.com', $input->email);
        self::assertSame('geheim', $input->currentPassword);
        self::assertNull($input->salutation);
        self::assertNull($input->firstName);
        self::assertNull($input->lastName);
        self::assertNull($input->birthday);
    }
}
