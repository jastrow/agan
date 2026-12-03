<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Customer\Salutation;
use App\Entity\Customer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class CustomerTest extends TestCase
{
    public function testNewCustomerIsUnverifiedWithNormalizedEmail(): void
    {
        $customer = $this->createCustomer('  Max.Muster@Example.COM ');

        self::assertSame('max.muster@example.com', $customer->getEmail());
        self::assertFalse($customer->isVerified());
        self::assertFalse($customer->isDeleted());
        self::assertNull($customer->getPendingEmail());
        self::assertSame('$argon2id$hash', $customer->getPassword());
        self::assertTrue(Uuid::isValid($customer->getUserIdentifier()));
    }

    public function testGetRolesReturnsNoRole(): void
    {
        self::assertSame([], $this->createCustomer('max.muster@example.com')->getRoles());
    }

    public function testReactivateOverwritesDataAndClearsDeletionPendingEmailAndVerification(): void
    {
        $customer = $this->createCustomer('max.muster@example.com');
        $customer->confirmRegistration();
        $customer->requestEmailChange('offene-aenderung@example.com');
        $customer->markDeleted(new \DateTimeImmutable('2026-03-01 12:00:00'));
        $originalId = $customer->getId()->toRfc4122();
        $newBirthday = new \DateTimeImmutable('1985-12-24');

        $customer->reactivate('$argon2id$neuer-hash', Salutation::Diverse, 'Alex', 'Neumann', $newBirthday);

        self::assertSame($originalId, $customer->getId()->toRfc4122());
        self::assertSame('max.muster@example.com', $customer->getEmail());
        self::assertSame('$argon2id$neuer-hash', $customer->getPassword());
        self::assertSame(Salutation::Diverse, $customer->getSalutation());
        self::assertSame('Alex', $customer->getFirstName());
        self::assertSame('Neumann', $customer->getLastName());
        self::assertSame('1985-12-24', $customer->getBirthday()->format('Y-m-d'));
        self::assertFalse($customer->isDeleted());
        self::assertFalse($customer->isVerified());
        self::assertNull($customer->getPendingEmail());
    }

    public function testStartEmailVerificationIssuesNewNonce(): void
    {
        $customer = $this->createCustomer('max.muster@example.com');

        $firstNonce = $customer->startEmailVerification();
        $secondNonce = $customer->startEmailVerification();

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $firstNonce);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $secondNonce);
        self::assertNotSame($firstNonce, $secondNonce);
        self::assertSame($secondNonce, $customer->getVerificationNonce());
    }

    public function testRequestEmailChangeNormalizesAndKeepsCurrentEmail(): void
    {
        $customer = $this->createCustomer('max.muster@example.com');
        $customer->confirmRegistration();

        $customer->requestEmailChange('  Neue.Adresse@Example.COM ');

        self::assertSame('max.muster@example.com', $customer->getEmail());
        self::assertSame('neue.adresse@example.com', $customer->getPendingEmail());
        self::assertTrue($customer->isVerified());
    }

    public function testConfirmEmailChangeMovesPendingEmail(): void
    {
        $customer = $this->createCustomer('max.muster@example.com');
        $customer->confirmRegistration();
        $customer->requestEmailChange('neue.adresse@example.com');
        $customer->startEmailVerification();
        $originalId = $customer->getId()->toRfc4122();

        $customer->confirmEmailChange();

        self::assertSame('neue.adresse@example.com', $customer->getEmail());
        self::assertNull($customer->getPendingEmail());
        self::assertNull($customer->getVerificationNonce(), 'Bestätigungslink muss danach verbraucht sein.');
        self::assertTrue($customer->isVerified());
        self::assertSame($originalId, $customer->getUserIdentifier());
    }

    private function createCustomer(string $email): Customer
    {
        return new Customer(
            $email,
            '$argon2id$hash',
            Salutation::from('herr'),
            'Max',
            'Muster',
            new \DateTimeImmutable('1990-05-17'),
        );
    }
}
