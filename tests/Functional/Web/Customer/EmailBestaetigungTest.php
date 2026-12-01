<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\VerificationLinkForger;
use App\Tests\Support\VerificationLinkFromMail;
use App\Tests\Support\CustomerWebLoginTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EmailBestaetigungTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string EMAIL = 'max.muster@example.com';

    public function testGueltigerLinkBestaetigtUndLeitetAufLogin(): void
    {
        $client = self::createClient();
        $link = $this->neueMailUndLink($client);

        $client->request('GET', '/registrierung/bestaetigen?' . http_build_query($link));

        self::assertResponseRedirects('/login', 303);
        self::assertTrue($this->customer()->isVerified());
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'bestätigt');
    }

    public function testEmailAenderungAngemeldetLeitetAufKonto(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'alt@example.com']);
        $this->customerEinloggen($client, 'alt@example.com');
        $client->request('GET', '/konto/email');
        $client->submitForm('E-Mail ändern', [
            'email_aendern[email]' => 'neu@example.com',
            'email_aendern[currentPassword]' => CustomerFactory::PASSWORD,
        ]);
        $link = VerificationLinkFromMail::url(self::getMailerMessage());

        $client->request('GET', $link);

        self::assertResponseRedirects('/konto', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'Neue E-Mail-Adresse bestätigt.');
    }

    public function testManipulierterLinkZeigtUngueltig(): void
    {
        $client = self::createClient();
        $link = $this->neueMailUndLink($client);
        $link['token'] = 'manipuliert';

        $client->request('GET', '/registrierung/bestaetigen?' . http_build_query($link));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'Der Bestätigungslink ist ungültig.');
        self::assertSelectorExists('main a[href="/registrierung/bestaetigung-erneut-senden"]');
        self::assertFalse($this->customer()->isVerified());
    }

    public function testAbgelaufenerLinkZeigtAbgelaufen(): void
    {
        $client = self::createClient();
        $link = $this->neueMailUndLink($client);
        $abgelaufen = $this->forger()->resign($link, ['expires' => (string) (time() - 60)]);

        $client->request('GET', '/registrierung/bestaetigen?' . http_build_query($abgelaufen));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'Der Bestätigungslink ist abgelaufen.');
        self::assertSelectorExists('main a[href="/registrierung/bestaetigung-erneut-senden"]');
    }

    public function testUeberholterLinkZeigtNichtMehrGueltig(): void
    {
        $client = self::createClient();
        $alterLink = $this->neueMailUndLink($client);
        $client->request('GET', '/registrierung/bestaetigung-erneut-senden');
        $client->submitForm('Bestätigungsmail senden', ['bestaetigung_erneut_senden[email]' => self::EMAIL]);

        $client->request('GET', '/registrierung/bestaetigen?' . http_build_query($alterLink));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'nicht mehr gültig');
        self::assertFalse($this->customer()->isVerified());
    }

    public function testLinkOhneParameterZeigtUngueltigStatt404(): void
    {
        $client = self::createClient();

        $client->request('GET', '/registrierung/bestaetigen');

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'Der Bestätigungslink ist ungültig.');
    }

    public function testBestaetigterLinkIstEinmalig(): void
    {
        $client = self::createClient();
        $link = $this->neueMailUndLink($client);
        $client->request('GET', '/registrierung/bestaetigen?' . http_build_query($link));

        $client->request('GET', '/registrierung/bestaetigen?' . http_build_query($link));

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('main', 'nicht mehr gültig');
    }

    /**
     * @return array<string, string>
     */
    private function neueMailUndLink(KernelBrowser $client): array
    {
        CustomerFactory::new()->create(['email' => self::EMAIL]);
        $client->request('GET', '/registrierung/bestaetigung-erneut-senden');
        $client->submitForm('Bestätigungsmail senden', ['bestaetigung_erneut_senden[email]' => self::EMAIL]);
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
