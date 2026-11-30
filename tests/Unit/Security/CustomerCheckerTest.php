<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Security\CustomerChecker;
use App\Security\DemoZugang;
use Symfony\Component\Uid\Uuid;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $checker = new CustomerChecker('dev');

        $checker->checkPreAuth($customer);
        $checker->checkPostAuth($customer);

        $this->addToAssertionCount(1);
    }

    public function testDemoCustomerIsAllowedInDev(): void
    {
        $customer = $this->createDemoCustomer(DemoZugang::CUSTOMER_IDS[0]);

        (new CustomerChecker('dev'))->checkPreAuth($customer);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('nonDevDemoCases')]
    public function testDemoCustomerIsRejectedOutsideDev(string $environment, string $id): void
    {
        $this->assertRejectedWithGenericAccountStatus($this->createDemoCustomer($id), $environment);
    }

    #[DataProvider('nonDevEnvironments')]
    public function testRegularCustomerPassesOutsideDev(string $environment): void
    {
        $customer = $this->createCustomer();
        $customer->confirmRegistration();

        (new CustomerChecker($environment))->checkPreAuth($customer);

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nonDevDemoCases(): iterable
    {
        foreach (['prod', 'test'] as $environment) {
            foreach (DemoZugang::CUSTOMER_IDS as $id) {
                yield $environment . ' ' . $id => [$environment, $id];
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonDevEnvironments(): iterable
    {
        yield 'prod' => ['prod'];
        yield 'test' => ['test'];
    }

    private function createDemoCustomer(string $id): Customer
    {
        $customer = $this->createCustomer();
        $customer->confirmRegistration();
        (new \ReflectionProperty(Customer::class, 'id'))->setValue($customer, Uuid::fromString($id));

        return $customer;
    }

    /**
     * Eine CustomUserMessage…-Exception würde ihre Meldung trotz `expose_security_errors: none`
     * an den Client geben und den Kontostatus verraten; erwartet ist die generische 401.
     */
    private function assertRejectedWithGenericAccountStatus(Customer $customer, string $environment = 'dev'): void
    {
        try {
            (new CustomerChecker($environment))->checkPreAuth($customer);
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
