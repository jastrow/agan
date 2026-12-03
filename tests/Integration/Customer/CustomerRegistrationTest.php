<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer;

use App\Customer\CustomerRegistration;
use App\Customer\Exception\EmailAlreadyTaken;
use App\Customer\RegistrationInput;
use App\Customer\Salutation;
use App\Tests\Factory\CustomerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CustomerRegistrationTest extends KernelTestCase
{
    public function testActiveEmailThrowsEmailAlreadyTaken(): void
    {
        CustomerFactory::createOne(['email' => 'vergeben@example.com']);

        $this->expectException(EmailAlreadyTaken::class);

        self::getContainer()->get(CustomerRegistration::class)->register(new RegistrationInput(
            'vergeben@example.com',
            'Sicheres-Passwort-2026!',
            Salutation::from('herr'),
            'Max',
            'Muster',
            new \DateTimeImmutable('1990-01-01'),
        ));
    }
}
