<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer;

use App\Customer\Exception\CurrentPasswordInvalid;
use App\Customer\Exception\EmailChangeLimitExceeded;
use App\Customer\ProfileChange;
use App\Customer\ProfileUpdater;
use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ProfileUpdaterTest extends KernelTestCase
{
    public function testLimitThrowsEmailChangeLimitExceededWithRetryAfter(): void
    {
        $customer = CustomerFactory::new()->verified()->create();
        $updater = self::getContainer()->get(ProfileUpdater::class);

        foreach (['a', 'b', 'c'] as $prefix) {
            $updater->update($customer, new ProfileChange(
                email: $prefix . '@example.com',
                currentPassword: CustomerFactory::PASSWORD,
            ));
        }

        try {
            $updater->update($customer, new ProfileChange(
                email: 'd@example.com',
                currentPassword: CustomerFactory::PASSWORD,
            ));
            self::fail('EmailChangeLimitExceeded erwartet.');
        } catch (EmailChangeLimitExceeded $e) {
            // Limiter and ClockInterface use the same (real) clock.
            self::assertEqualsWithDelta(3600, $e->retryAfterSeconds, 5);
        }
    }

    public function testMissingPasswordIsRejectedAsMissing(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->expectException(CurrentPasswordInvalid::class);
        $this->expectExceptionMessage('Aktuelles Passwort fehlt');

        self::getContainer()->get(ProfileUpdater::class)->update($customer, new ProfileChange(email: 'x@example.com'));
    }

    public function testWrongPasswordIsRejectedAsWrong(): void
    {
        $customer = CustomerFactory::new()->verified()->create();

        $this->expectException(CurrentPasswordInvalid::class);
        $this->expectExceptionMessage('Aktuelles Passwort ist falsch');

        self::getContainer()->get(ProfileUpdater::class)->update($customer, new ProfileChange(
            email: 'x@example.com',
            currentPassword: 'falsch',
        ));
    }
}
