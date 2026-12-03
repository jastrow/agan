<?php

declare(strict_types=1);

namespace App\Tests\Unit\Validator;

use App\Validator\Adult;
use App\Validator\AdultValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<AdultValidator>
 */
final class AdultValidatorTest extends ConstraintValidatorTestCase
{
    private const string TODAY = '2026-06-15 10:00:00';

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new AdultValidator(new MockClock(self::TODAY));
    }

    public function testBirthdayInTheFutureIsRejected(): void
    {
        $this->validator->validate('2026-06-16', new Adult());

        $this->assertSingleViolation('Geburtstag muss in der Vergangenheit liegen');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function underageBirthdayProvider(): iterable
    {
        yield 'born today' => ['2026-06-15'];
        yield 'turns 18 tomorrow' => ['2008-06-16'];
        yield 'clearly younger' => ['2015-01-01'];
    }

    #[DataProvider('underageBirthdayProvider')]
    public function testCustomerYoungerThan18IsRejected(string $birthday): void
    {
        $this->validator->validate($birthday, new Adult());

        $this->assertSingleViolation('Mindestalter 18 Jahre');
    }

    public function testEighteenthBirthdayTodayIsAccepted(): void
    {
        $this->validator->validate('2008-06-15', new Adult());

        $this->assertNoViolation();
    }

    public function testCustomerOlderThan18IsAccepted(): void
    {
        $this->validator->validate('1990-05-17', new Adult());

        $this->assertNoViolation();
    }

    public function testNullIsLeftToNotBlank(): void
    {
        $this->validator->validate(null, new Adult());

        $this->assertNoViolation();
    }

    public function testEmptyStringIsLeftToNotBlank(): void
    {
        $this->validator->validate('', new Adult());

        $this->assertNoViolation();
    }

    private function assertSingleViolation(string $expectedMessage): void
    {
        $violations = $this->context->getViolations();

        self::assertCount(1, $violations);
        self::assertSame($expectedMessage, $violations->get(0)->getMessage());
    }
}
