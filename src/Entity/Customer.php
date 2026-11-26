<?php

declare(strict_types=1);

namespace App\Entity;

use App\Customer\EmailNormalizer;
use App\Customer\Salutation;
use App\Repository\CustomerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: CustomerRepository::class)]
#[ORM\Table(name: 'customer')]
#[ORM\UniqueConstraint(name: 'uniq_customer_email', columns: ['email'])]
final class Customer implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 254)]
    private string $email;

    #[ORM\Column(length: 255)]
    private string $password;

    #[ORM\Column(length: 10, enumType: Salutation::class)]
    private Salutation $salutation;

    #[ORM\Column(length: 255)]
    private string $firstName;

    #[ORM\Column(length: 255)]
    private string $lastName;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $birthday;

    #[ORM\Column(options: ['default' => false])]
    private bool $verified = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(length: 254, nullable: true)]
    private ?string $pendingEmail = null;

    /** Neu je Bestätigungsmail; macht ältere Links ungültig und den aktuellen nach Erfolg einmalig. */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $verificationNonce = null;

    public function __construct(
        string $email,
        string $passwordHash,
        Salutation $salutation,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $birthday,
    ) {
        $this->id = Uuid::v7();
        $this->email = EmailNormalizer::normalize($email);
        $this->password = $passwordHash;
        $this->salutation = $salutation;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->birthday = $birthday;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function getSalutation(): Salutation
    {
        return $this->salutation;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getBirthday(): \DateTimeImmutable
    {
        return $this->birthday;
    }

    public function getVerificationNonce(): ?string
    {
        return $this->verificationNonce;
    }

    public function isVerified(): bool
    {
        return $this->verified;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    /**
     * UUID statt E-Mail, damit JWT und Refresh-Token einen E-Mail-Wechsel überstehen.
     */
    public function getUserIdentifier(): string
    {
        return $this->id->toRfc4122();
    }

    /**
     * Projektweit keine Rollen; Zugriff ergibt sich allein aus der Anmeldung.
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        return [];
    }

    /**
     * Gelöschtes Konto wird bei erneuter Registrierung mit derselben E-Mail wiederverwendet (gleiche ID).
     */
    public function reactivate(
        string $passwordHash,
        Salutation $salutation,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $birthday,
    ): void {
        $this->password = $passwordHash;
        $this->salutation = $salutation;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->birthday = $birthday;
        $this->deletedAt = null;
        $this->verified = false;
        $this->pendingEmail = null;
        $this->verificationNonce = null;
    }

    public function startEmailVerification(): string
    {
        $this->verificationNonce = bin2hex(random_bytes(16));

        return $this->verificationNonce;
    }

    public function confirmRegistration(): void
    {
        $this->verified = true;
        $this->verificationNonce = null;
    }

    public function updateProfile(
        Salutation $salutation,
        string $firstName,
        string $lastName,
        \DateTimeImmutable $birthday,
    ): void {
        $this->salutation = $salutation;
        $this->firstName = $firstName;
        $this->lastName = $lastName;
        $this->birthday = $birthday;
    }

    /**
     * Die neue Adresse gilt erst nach Bestätigung (confirmEmailChange); bis dahin meldet die aktuelle E-Mail an.
     */
    public function requestEmailChange(string $newEmail): void
    {
        $this->pendingEmail = EmailNormalizer::normalize($newEmail);
    }

    /**
     * Bestätigungsstatus bleibt erhalten; Nonce wird verbraucht, damit der Link einmalig ist.
     */
    public function confirmEmailChange(): void
    {
        if ($this->pendingEmail === null) {
            throw new \LogicException('Keine ausstehende E-Mail-Änderung zum Bestätigen.');
        }

        $this->email = $this->pendingEmail;
        $this->pendingEmail = null;
        $this->verificationNonce = null;
    }

    public function discardPendingEmail(): void
    {
        $this->pendingEmail = null;
        $this->verificationNonce = null;
    }

    public function changePassword(string $passwordHash): void
    {
        $this->password = $passwordHash;
    }

    public function markDeleted(\DateTimeImmutable $now): void
    {
        $this->deletedAt = $now;
    }
}
