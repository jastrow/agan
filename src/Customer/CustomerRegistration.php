<?php

declare(strict_types=1);

namespace App\Customer;

use App\Api\V1\Request\RegisterCustomerRequest;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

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
     * @throws ValidationFailedException wenn die E-Mail zu einem aktiven Konto gehört
     */
    public function register(RegisterCustomerRequest $request): Customer
    {
        $existingCustomer = $this->customerRepository->findOneByEmail($request->email);
        if ($existingCustomer !== null && !$existingCustomer->isDeleted()) {
            throw EmailAlreadyTaken::violation();
        }

        $passwordHash = $this->passwordHasherFactory->getPasswordHasher(Customer::class)->hash($request->password);
        $salutation = Salutation::from($request->salutation);
        $birthday = BirthdayParser::parse($request->birthday);

        if ($existingCustomer !== null) {
            $existingCustomer->reactivate(
                passwordHash: $passwordHash,
                salutation: $salutation,
                firstName: $request->firstName,
                lastName: $request->lastName,
                birthday: $birthday,
            );
            $customer = $existingCustomer;
        } else {
            $customer = new Customer(
                email: $request->email,
                passwordHash: $passwordHash,
                salutation: $salutation,
                firstName: $request->firstName,
                lastName: $request->lastName,
                birthday: $birthday,
            );
            $this->entityManager->persist($customer);
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Paralleler Request hat dieselbe E-Mail zwischen Prüfung und flush registriert.
            throw EmailAlreadyTaken::violation();
        }

        $this->emailVerificationSender->sendForRegistration($customer);

        return $customer;
    }
}
