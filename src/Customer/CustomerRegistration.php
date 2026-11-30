<?php

declare(strict_types=1);

namespace App\Customer;

use App\Customer\Exception\EmailAlreadyTaken;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class CustomerRegistration
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomerRepository $customerRepository,
        private PasswordHasherFactoryInterface $passwordHasherFactory,
        private EmailVerificationSender $emailVerificationSender,
    ) {
    }

    /**
     * @throws EmailAlreadyTaken wenn die E-Mail zu einem aktiven Konto gehört
     */
    public function register(RegistrationInput $input): Customer
    {
        $existingCustomer = $this->customerRepository->findOneByEmail($input->email);
        if ($existingCustomer !== null && !$existingCustomer->isDeleted()) {
            throw new EmailAlreadyTaken();
        }

        $passwordHash = $this->passwordHasherFactory->getPasswordHasher(Customer::class)->hash($input->password);

        if ($existingCustomer !== null) {
            $existingCustomer->reactivate(
                passwordHash: $passwordHash,
                salutation: $input->salutation,
                firstName: $input->firstName,
                lastName: $input->lastName,
                birthday: $input->birthday,
            );
            $customer = $existingCustomer;
        } else {
            $customer = new Customer(
                email: $input->email,
                passwordHash: $passwordHash,
                salutation: $input->salutation,
                firstName: $input->firstName,
                lastName: $input->lastName,
                birthday: $input->birthday,
            );
            $this->entityManager->persist($customer);
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Paralleler Request hat dieselbe E-Mail zwischen Prüfung und flush registriert.
            throw new EmailAlreadyTaken();
        }

        $this->emailVerificationSender->sendForRegistration($customer);

        return $customer;
    }
}
