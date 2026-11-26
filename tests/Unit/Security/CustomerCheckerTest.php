<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Security\CustomerChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AccountStatusException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class CustomerCheckerTest extends TestCase
{
    public function testUnverifiedCustomerIsRejectedBeforeAuthentication(): void
    {
        $this->assertRejectedWithGenericAccountStatus($this->createCustomer());
    }

    public function testDeletedCustomerIsRejectedBeforeAuthentication(): void
    {
        $customer = $this->createCustomer();
        $customer->confirmRegistration();
        $customer->markDeleted(new \DateTimeImmutable('2026-03-01 12:00:00'));

        $this->assertRejectedWithGenericAccountStatus($customer);
    }

    public function testVerifiedActiveCustomerPassesAllChecks(): void
    {
        $customer = $this->createCustomer();
        $customer->confirmRegistration();
        $checker = new CustomerChecker();

        $checker->checkPreAuth($customer);
        $checker->checkPostAuth($customer);

        $this->addToAssertionCount(1);
    }

    /**
     * Eine CustomUserMessage…-Exception würde ihre Meldung trotz `expose_security_errors: none`
     * an den Client geben und den Kontostatus verraten; erwartet ist die generische 401.
     */
    private function assertRejectedWithGenericAccountStatus(Customer $customer): void
    {
        try {
            (new CustomerChecker())->checkPreAuth($customer);
        } catch (AccountStatusException $exception) {
            self::assertNotInstanceOf(CustomUserMessageAccountStatusException::class, $exception);
            self::assertSame($customer, $exception->getUser());

            return;
        }

        self::fail('Erwartete AccountStatusException wurde nicht geworfen.');
    }

    private function createCustomer(): Customer
    {
        return new Customer(
            'max.muster@example.com',
            '$argon2id$hash',
            Salutation::Herr,
            'Max',
            'Muster',
            new \DateTimeImmutable('1990-05-17'),
        );
    }
}
