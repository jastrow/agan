<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer;

use App\Customer\CustomerRegistration;
use App\Customer\EmailVerificationConfirmer;
use App\Customer\EmailVerificationPurpose;
use App\Customer\Exception\EmailVerificationFailed;
use App\Customer\Exception\EmailVerificationFailureReason;
use App\Customer\RegistrationInput;
use App\Customer\Salutation;
use App\Customer\VerificationLink;
use App\Tests\Support\VerificationLinkFromMail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class EmailVerificationConfirmerTest extends KernelTestCase
{
    public function testUngueltigeIdIstInvalidLink(): void
    {
        $this->expectLinkFailure($this->link(['id' => 'keine-uuid']), EmailVerificationFailureReason::InvalidLink);
    }

    public function testUnbekannterPurposeIstInvalidLink(): void
    {
        $this->expectLinkFailure(
            $this->link(['purpose' => 'unbekannt']),
            EmailVerificationFailureReason::InvalidLink,
        );
    }

    public function testLieferntPurposeZurueck(): void
    {
        $this->registrieren();
        $link = $this->link([]);

        $purpose = self::getContainer()->get(EmailVerificationConfirmer::class)->confirm($link);

        self::assertSame(EmailVerificationPurpose::Registration, $purpose);
    }

    private function expectLinkFailure(VerificationLink $link, EmailVerificationFailureReason $reason): void
    {
        try {
            self::getContainer()->get(EmailVerificationConfirmer::class)->confirm($link);
            self::fail('EmailVerificationFailed erwartet.');
        } catch (EmailVerificationFailed $e) {
            self::assertSame($reason, $e->reason());
        }
    }

    private function registrieren(): void
    {
        self::getContainer()->get(CustomerRegistration::class)->register(new RegistrationInput(
            'neu@example.com',
            'Sicheres-Passwort-2026!',
            Salutation::from('frau'),
            'Anna',
            'Test',
            new \DateTimeImmutable('1990-01-01'),
        ));
    }

    /**
     * Ohne Overrides ein echter Link aus der Registrierungsmail, sonst frei erfundene Felder.
     *
     * @param array<string, string> $overrides
     */
    private function link(array $overrides): VerificationLink
    {
        $parameter = $overrides === []
            ? VerificationLinkFromMail::queryParameters(self::getMailerMessage())
            : [
                'id' => '0197f3a0-0000-7000-8000-000000000000',
                'purpose' => 'registration',
                'nonce' => 'n',
                'expires' => '1',
                'token' => 't',
                'signature' => 's',
                ...$overrides,
            ];

        return new VerificationLink(
            $parameter['id'],
            $parameter['purpose'],
            $parameter['nonce'],
            $parameter['expires'],
            $parameter['token'],
            $parameter['signature'],
        );
    }
}
