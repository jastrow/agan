<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\VerificationLinkForger;
use App\Tests\Support\VerificationLinkFromMail;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EmailVerificationTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string EMAIL = 'max.muster@example.com';

    public function testValidLinkVerifiesAndRedirectsToLogin(): void
    {
        $client = self::createClient();
        $link = $this->newMailAndLink($client);

        $client->request('GET', '/registration/verify?' . http_build_query($link));

        self::assertResponseRedirects('/login', 303);
        self::assertTrue($this->customer()->isVerified());
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages', 'bestätigt');
    }

    public function testEmailChangeLoggedInRedirectsToAccount(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'old@example.com']);
        $this->customerLogin($client, 'old@example.com');
        $client->request('GET', '/account/email');
        $client->submitForm('E-Mail ändern', [
            'change_email[email]' => 'new@example.com',
            'change_email[currentPassword]' => CustomerFactory::PASSWORD,
        ]);
        $link = VerificationLinkFromMail::url(self::getMailerMessage());

        $client->request('GET', $link);

        self::assertResponseRedirects('/account', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-messages', 'Neue E-Mail-Adresse bestätigt.');
    }

    public function testManipulatedLinkShowsInvalid(): void
    {
        $client = self::createClient();
        $link = $this->newMailAndLink($client);
        $link['token'] = 'manipuliert';

        $client->request('GET', '/registration/verify?' . http_build_query($link));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'Der Bestätigungslink ist ungültig.');
        self::assertSelectorExists('main a[href="/registration/resend-verification"]');
        self::assertFalse($this->customer()->isVerified());
    }

    public function testExpiredLinkShowsExpired(): void
    {
        $client = self::createClient();
        $link = $this->newMailAndLink($client);
        $expired = $this->forger()->resign($link, ['expires' => (string) (time() - 60)]);

        $client->request('GET', '/registration/verify?' . http_build_query($expired));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'Der Bestätigungslink ist abgelaufen.');
        self::assertSelectorExists('main a[href="/registration/resend-verification"]');
    }

    public function testOutdatedLinkShowsNoLongerValid(): void
    {
        $client = self::createClient();
        $previousLink = $this->newMailAndLink($client);
        $client->request('GET', '/registration/resend-verification');
        $client->submitForm('Bestätigungsmail senden', ['resend_verification[email]' => self::EMAIL]);

        $client->request('GET', '/registration/verify?' . http_build_query($previousLink));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'nicht mehr gültig');
        self::assertFalse($this->customer()->isVerified());
    }

    public function testLinkWithoutParametersShowsInvalidInsteadOf404(): void
    {
        $client = self::createClient();

        $client->request('GET', '/registration/verify');

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'Der Bestätigungslink ist ungültig.');
    }

    public function testVerifiedLinkIsSingleUse(): void
    {
        $client = self::createClient();
        $link = $this->newMailAndLink($client);
        $client->request('GET', '/registration/verify?' . http_build_query($link));

        $client->request('GET', '/registration/verify?' . http_build_query($link));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'nicht mehr gültig');
    }

    /**
     * @return array<string, string>
     */
    private function newMailAndLink(KernelBrowser $client): array
    {
        CustomerFactory::new()->create(['email' => self::EMAIL]);
        $client->request('GET', '/registration/resend-verification');
        $client->submitForm('Bestätigungsmail senden', ['resend_verification[email]' => self::EMAIL]);
        self::assertEmailCount(1);

        return VerificationLinkFromMail::queryParameters(self::getMailerMessage());
    }

    private function customer(): Customer
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Customer::class)->findOneBy(['email' => self::EMAIL])
            ?? self::fail('Customer fehlt');
    }

    private function forger(): VerificationLinkForger
    {
        return new VerificationLinkForger(self::getContainer()->getParameter('kernel.secret'));
    }
}
