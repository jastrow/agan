<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class AdminPasswordTest extends KernelTestCase
{
    public function testEmptyHashNeverVerifies(): void
    {
        self::bootKernel();
        $factory = self::getContainer()->get('security.password_hasher_factory');
        self::assertInstanceOf(PasswordHasherFactoryInterface::class, $factory);
        $hasher = $factory->getPasswordHasher(InMemoryUser::class);

        foreach (['', 'admin', 'Admin-Test-Passwort-2026!'] as $plainPassword) {
            self::assertFalse($hasher->verify('', $plainPassword));
        }
    }
}
