<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Uid\Uuid;

final class KontoPasswortTest extends WebTestCase
{
    use CustomerWebLoginTrait;

    private const string NEUES_PASSWORT = 'Ganz-Neues-Passwort-2027!';

    private ?Uuid $kundenId = null;

    public function testPasswortAendernLeitetMitFlashAufKontoUndBleibtAngemeldet(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');

        $this->passwortAendern($client);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/konto');
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('#flash-meldungen', 'Passwort geändert.');
    }

    public function testDanachLoginNurMitNeuemPasswort(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $this->passwortAendern($client);
        $client->restart();

        $this->customerAnmelden($client, 'max@example.com');
        self::assertResponseRedirects('/login');

        $this->customerEinloggen($client, 'max@example.com', self::NEUES_PASSWORT);
    }

    public function testFalschesAktuellesPasswortWirdAbgelehntUndHashBleibt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $alterHash = $this->customer()->getPassword();

        $this->passwortAendern($client, aktuell: 'falsch-falsch-falsch');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort ist falsch');
        self::assertSame($alterHash, $this->customer()->getPassword());
    }

    public function testFehlendesAktuellesPasswortWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $alterHash = $this->customer()->getPassword();

        $this->passwortAendern($client, aktuell: '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Aktuelles Passwort fehlt');
        self::assertSame($alterHash, $this->customer()->getPassword());
    }

    public function testNeuesPasswortVerletztRegelnWirdAbgelehnt(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $alterHash = $this->customer()->getPassword();

        $this->passwortAendern($client, neu: 'kurz');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Passwort muss mindestens 12 Zeichen lang sein');
        self::assertSame($alterHash, $this->customer()->getPassword());
    }

    public function testWiederholungStimmtNichtUeberein(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $alterHash = $this->customer()->getPassword();

        $this->passwortAendern($client, wiederholung: 'Etwas-Anderes-Passwort-2027!');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Die Passwörter stimmen nicht überein.');
        self::assertSame($alterHash, $this->customer()->getPassword());
    }

    public function testOhneCsrfTokenWirdNichtGeaendert(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $alterHash = $this->customer()->getPassword();

        $client->request('POST', '/konto/passwort', ['passwort_aendern' => [
            'currentPassword' => CustomerFactory::PASSWORD,
            'newPassword' => ['first' => self::NEUES_PASSWORT, 'second' => self::NEUES_PASSWORT],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($alterHash, $this->customer()->getPassword());
    }

    public function testAndereSitzungWirdNachPasswortAenderungAbgemeldet(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerEinloggen($client, 'max@example.com');
        $ersteSitzung = $client->getCookieJar()->all();
        $client->restart();
        $this->customerEinloggen($client, 'max@example.com');
        $this->passwortAendern($client);
        $client->followRedirect();
        self::assertResponseStatusCodeSame(200);

        foreach ($ersteSitzung as $cookie) {
            $client->getCookieJar()->set($cookie);
        }
        $client->request('GET', '/konto');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testPasswortAendernStelltKeinNeuesRememberMeCookieAus(): void
    {
        $client = self::createClient();
        $this->kunde();
        $this->customerAnmelden($client, 'max@example.com', angemeldetBleiben: true);
        $this->passwortAendern($client);

        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->rememberMeCookie($client->getResponse()->headers->getCookies()));

        $client->followRedirect();

        self::assertResponseStatusCodeSame(200);
        self::assertNull($this->rememberMeCookie($client->getResponse()->headers->getCookies()));
    }

    /**
     * @param array<int, Cookie> $cookies
     */
    private function rememberMeCookie(array $cookies): ?Cookie
    {
        foreach ($cookies as $cookie) {
            if ('REMEMBERME' !== $cookie->getName()) {
                continue;
            }
            if (null !== $cookie->getValue() && 'deleted' !== $cookie->getValue()) {
                return $cookie;
            }
        }

        return null;
    }

    private function passwortAendern(
        KernelBrowser $client,
        string $aktuell = CustomerFactory::PASSWORD,
        string $neu = self::NEUES_PASSWORT,
        ?string $wiederholung = null,
    ): void {
        $client->request('GET', '/konto/passwort');
        $client->submitForm('Passwort ändern', [
            'passwort_aendern[currentPassword]' => $aktuell,
            'passwort_aendern[newPassword][first]' => $neu,
            'passwort_aendern[newPassword][second]' => $wiederholung ?? $neu,
        ]);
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
