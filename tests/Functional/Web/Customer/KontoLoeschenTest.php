<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Uid\Uuid;

final class KontoLoeschenTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private ?Uuid $kundenId = null;

    public function testFormularZeigtHinweisUndLoeschButton(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/konto/loeschen');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('main button.btn-danger');
        self::assertSelectorTextContains('main', 'Warenkorb');
    }

    public function testFalschesPasswortWirdAbgelehntUndKontoBleibt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->loeschen($client, passwort: 'falsch-falsch-falsch');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort ist falsch');
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testFehlendesPasswortWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->loeschen($client, passwort: '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort fehlt');
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testOhneCheckboxWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->loeschen($client, bestaetigt: false);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bitte bestätige');
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testOhneCsrfTokenWirdNichtGeloescht(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('POST', '/konto/loeschen', ['konto_loeschen' => [
            'currentPassword' => CustomerFactory::PASSWORD,
            'bestaetigung' => '1',
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertFalse($this->customer()->isDeleted());
    }

    public function testLoeschenMeldetAbUndLeitetMitFlashAufStartseite(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->loeschen($client);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/');
        self::assertTrue($this->customer()->isDeleted());
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen', 'Konto gelöscht.');
        self::assertSelectorExists('a.nav-link[href^="/login"]');
    }

    public function testLoeschenEntferntRememberMeCookie(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);
        self::assertNotNull($client->getCookieJar()->get('REMEMBERME'));

        $this->loeschen($client);

        $geloescht = false;
        foreach ($client->getResponse()->headers->getCookies() as $cookie) {
            if ('REMEMBERME' === $cookie->getName()) {
                $geloescht = $cookie->getExpiresTime() < time() || null === $cookie->getValue();
            }
        }
        self::assertTrue($geloescht, 'Antwort muss das REMEMBERME-Cookie löschen.');
    }

    public function testKontoIstNachLoeschenNichtMehrErreichbar(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $this->loeschen($client);

        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLoginNachLoeschenNichtMoeglich(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $this->loeschen($client);
        $client->restart();

        $this->customerAnmelden($client, 'max@example.com');

        self::assertResponseRedirects('/login');
    }

    public function testAndereSitzungIstNachLoeschenAbgemeldet(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $ersteSitzung = $client->getCookieJar()->all();
        $client->restart();
        $this->customerEinloggen($client, 'max@example.com');
        $this->loeschen($client);

        $client->restart();
        foreach ($ersteSitzung as $cookie) {
            $client->getCookieJar()->set($cookie);
        }
        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testRememberMeNachLoeschenMeldetNichtAn(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);
        $cookie = $client->getCookieJar()->get('REMEMBERME') ?? self::fail('REMEMBERME fehlt');
        $this->loeschen($client);
        $client->restart();
        $client->getCookieJar()->set($cookie);

        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    private function loeschen(
        KernelBrowser $client,
        string $passwort = CustomerFactory::PASSWORD,
        bool $bestaetigt = true,
    ): void {
        $client->request('GET', '/konto/loeschen');
        $werte = ['konto_loeschen[currentPassword]' => $passwort];
        $formular = $client->getCrawler()->selectButton('Konto endgültig löschen')->form($werte);
        if ($bestaetigt) {
            $feld = $formular['konto_loeschen[bestaetigung]'];
            \assert($feld instanceof ChoiceFormField);
            $feld->tick();
        }
        $client->submit($formular);
    }

    private function kunde(): Customer
    {
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->kundenId = $customer->getId();

        return $customer;
    }

    private function customer(): Customer
    {
        $em = self::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(Customer::class)->find($this->kundenId)
            ?? self::fail('Customer fehlt');
    }
}
