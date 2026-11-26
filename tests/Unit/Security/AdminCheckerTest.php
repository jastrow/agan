<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\AdminChecker;
use App\Security\Exception\AdminMisconfigured;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Uid\Uuid;

final class AdminCheckerTest extends TestCase
{
    public function testUuidIdentifierIsRejected(): void
    {
        $checker = new AdminChecker();

        $this->expectException(AdminMisconfigured::class);

        $checker->checkPreAuth(new InMemoryUser(Uuid::v7()->toRfc4122(), 'hash'));
    }

    public function testRegularIdentifierPasses(): void
    {
        $checker = new AdminChecker();

        $checker->checkPreAuth(new InMemoryUser('admin', 'hash'));
        $checker->checkPostAuth(new InMemoryUser('admin', 'hash'));

        $this->addToAssertionCount(1);
    }
}
