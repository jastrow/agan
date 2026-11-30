<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\AdminChecker;
use App\Security\DemoZugang;
use App\Security\Exception\AdminMisconfigured;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Uid\Uuid;

final class AdminCheckerTest extends TestCase
{
    public function testUuidIdentifierIsRejected(): void
    {
        $checker = new AdminChecker('dev');

        $this->expectException(AdminMisconfigured::class);

        $checker->checkPreAuth(new InMemoryUser(Uuid::v7()->toRfc4122(), 'hash'));
    }

    public function testRegularIdentifierPasses(): void
    {
        $checker = new AdminChecker('dev');

        $checker->checkPreAuth(new InMemoryUser('admin', 'hash'));
        $checker->checkPostAuth(new InMemoryUser('admin', 'hash'));

        $this->addToAssertionCount(1);
    }

    public function testDemoHashIsAllowedInDev(): void
    {
        (new AdminChecker('dev'))->checkPreAuth(new InMemoryUser('admin', DemoZugang::ADMIN_PASSWORD_HASH));

        $this->addToAssertionCount(1);
    }

    #[DataProvider('nonDevEnvironments')]
    public function testDemoHashIsRejectedOutsideDev(string $environment): void
    {
        $user = new InMemoryUser('admin', DemoZugang::ADMIN_PASSWORD_HASH);

        try {
            (new AdminChecker($environment))->checkPreAuth($user);
        } catch (AdminMisconfigured $exception) {
            self::assertSame($user, $exception->getUser());

            return;
        }

        self::fail('Demo-Hash außerhalb dev muss abgelehnt werden.');
    }

    #[DataProvider('nonDevEnvironments')]
    public function testOwnHashPassesOutsideDev(string $environment): void
    {
        (new AdminChecker($environment))->checkPreAuth(new InMemoryUser('admin', '$2y$13$eigenerHash'));

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonDevEnvironments(): iterable
    {
        yield 'prod' => ['prod'];
        yield 'test' => ['test'];
    }
}
