<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Customer\Salutation;
use App\Entity\Customer;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Erzeugt Customer über den echten Konstruktor und die Fachmethoden der Entity,
 * damit Testdaten dieselben Invarianten haben wie produktiv angelegte Datensätze.
 *
 * Attribut `password` ist Klartext; gespeichert wird nur der Hash.
 *
 * @extends PersistentObjectFactory<Customer>
 */
final class CustomerFactory extends PersistentObjectFactory
{
    public const string PASSWORD = 'Sicheres-Passwort-2026!';

    public function __construct(private readonly PasswordHasherFactoryInterface $passwordHasherFactory)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Customer::class;
    }

    public function verified(): static
    {
        return $this->with(['verified' => true]);
    }

    public function deleted(\DateTimeImmutable $deletedAt = new \DateTimeImmutable('2026-01-01 00:00:00')): static
    {
        return $this->with(['deletedAt' => $deletedAt]);
    }

    public function withPendingEmail(string $pendingEmail = 'neue-adresse@example.com'): static
    {
        return $this->with(['pendingEmail' => $pendingEmail]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'password' => self::PASSWORD,
            'salutation' => Salutation::from('herr'),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'birthday' => new \DateTimeImmutable('1990-05-17'),
            'verified' => false,
            'deletedAt' => null,
            'pendingEmail' => null,
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(fn (array $attributes): Customer => $this->instantiate($attributes));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function instantiate(array $attributes): Customer
    {
        $plainPassword = $attributes['password'];
        $salutation = $attributes['salutation'];
        $birthday = $attributes['birthday'];
        $deletedAt = $attributes['deletedAt'];
        $pendingEmail = $attributes['pendingEmail'];
        \assert(\is_string($plainPassword));
        \assert($salutation instanceof Salutation);
        \assert($birthday instanceof \DateTimeImmutable);
        \assert($deletedAt === null || $deletedAt instanceof \DateTimeImmutable);
        \assert($pendingEmail === null || \is_string($pendingEmail));

        $customer = new Customer(
            (string) $attributes['email'],
            $this->passwordHasherFactory->getPasswordHasher(Customer::class)->hash($plainPassword),
            $salutation,
            (string) $attributes['firstName'],
            (string) $attributes['lastName'],
            $birthday,
        );

        if ($attributes['verified'] === true) {
            $customer->confirmRegistration();
        }

        if ($pendingEmail !== null) {
            $customer->requestEmailChange($pendingEmail);
        }

        if ($deletedAt !== null) {
            $customer->markDeleted($deletedAt);
        }

        return $customer;
    }
}
