<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\FieldErrors;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class FieldErrorsTest extends TestCase
{
    public function testThrowIfAnyDoesNotThrowWithoutErrors(): void
    {
        (new FieldErrors())->throwIfAny();

        $this->addToAssertionCount(1);
    }

    public function testThrowIfAnyReportsAllErrorsTogether(): void
    {
        $errors = new FieldErrors();
        $errors->add('colorId', 'Unbekannt oder gelöscht.');
        $errors->add('productVersionId', 'Unbekannt oder gelöscht.');

        try {
            $errors->throwIfAny();
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertCount(2, $exception->getViolations());
            self::assertSame('colorId', $exception->getViolations()->get(0)->getPropertyPath());
            self::assertSame('productVersionId', $exception->getViolations()->get(1)->getPropertyPath());
        }
    }
}
