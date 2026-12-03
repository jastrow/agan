<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\VerificationLinkFromMail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ResendVerificationTest extends WebTestCase
{
    private const string MESSAGE = 'Falls ein unbestätigtes Konto mit dieser E-Mail-Adresse existiert, '
        . 'haben wir eine Bestätigungsmail gesendet.';

    public function testPageIsReachable(): void
    {
        $client = self::createClient();
        $client->request('GET', '/registrierung/bestaetigung-erneut-senden');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('input[name="bestaetigung_erneut_senden[email]"]');
        self::assertSelectorExists(
            'input[name="bestaetigung_erneut_senden[_token]"][data-controller="csrf-protection"]',
        );
    }

    public function testUnverifiedEmailReceivesNewMail(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->create(['email' => 'neu@example.com']);

        $this->submitRequest($client, 'neu@example.com');

        self::assertResponseRedirects('/login', 303);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail('Keine Mail');
        self::assertEmailAddressContains($mail, 'To', 'neu@example.com');
        self::assertNotSame('', VerificationLinkFromMail::url(self::getMailerMessage()));
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', self::MESSAGE);
    }

    #[DataProvider('noMailCases')]
    public function testOtherCasesSameResponseWithoutMail(string $email, ?string $state): void
    {
        $client = self::createClient();
        match ($state) {
            'bestaetigt' => CustomerFactory::new()->verified()->create(['email' => $email]),
            'geloescht' => CustomerFactory::new()->deleted()->create(['email' => $email]),
            default => null,
        };

        $this->submitRequest($client, $email);

        self::assertResponseRedirects('/login', 303);
        self::assertEmailCount(0);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', self::MESSAGE);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function noMailCases(): iterable
    {
        yield 'unknown' => ['unbekannt@example.com', null];
        yield 'verified' => ['bestaetigt@example.com', 'bestaetigt'];
        yield 'deleted' => ['geloescht@example.com', 'geloescht'];
    }

    public function testInvalidEmailShowsMessageAnd422(): void
    {
        $client = self::createClient();

        $this->submitRequest($client, 'keine-email');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'E-Mail ungültig');
    }

    public function testFourthRequestIsThrottled(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        CustomerFactory::new()->create(['email' => 'neu@example.com']);

        for ($i = 0; $i < 3; ++$i) {
            $this->submitRequest($client, 'neu@example.com');
            self::assertResponseRedirects('/login', 303);
        }
        $this->submitRequest($client, 'neu@example.com');

        self::assertResponseStatusCodeSame(429);
    }

    private function submitRequest(KernelBrowser $client, string $email): void
    {
        $client->request('GET', '/registrierung/bestaetigung-erneut-senden');
        $client->submitForm('Bestätigungsmail senden', ['bestaetigung_erneut_senden[email]' => $email]);
    }
}
