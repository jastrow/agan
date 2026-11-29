<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Entity\Ware;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\AdminWebLoginTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class WareLoeschenTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use ClockSensitiveTrait;
    use Factories;

    public function testLoeschenMitCsrfSoftDelete(): void
    {
        $client = $this->admin();
        $ware = WareFactory::createOne();

        $this->loeschenUeberListe($client, $ware);

        self::assertResponseRedirects('/admin/waren', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Ware gelöscht.');
        $this->entityManager()->clear();
        self::assertNotNull($this->entityManager()->find(Ware::class, $ware->getId())?->getGeloeschtAm());
    }

    public function testLoeschenOhneTokenAbgelehnt403(): void
    {
        $client = $this->admin();
        $ware = WareFactory::createOne();
        $client->request('GET', '/admin/waren');

        $client->request('POST', $this->url($ware));

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->geloeschtAm($ware));
    }

    public function testLoeschenMitUngueltigemTokenAbgelehnt403(): void
    {
        $client = $this->admin();
        $ware = WareFactory::createOne();
        $client->request('GET', '/admin/waren');

        $client->request('POST', $this->url($ware), ['_csrf_token' => 'falsch']);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->geloeschtAm($ware));
    }

    public function testLoeschenFremdeOrigin403(): void
    {
        $client = $this->admin();
        $ware = WareFactory::createOne();
        $token = $this->tokenAusListe($client);

        $client->request('POST', $this->url($ware), ['_csrf_token' => $token], server: [
            'HTTP_SEC_FETCH_SITE' => 'cross-site',
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_REFERER' => 'https://evil.example/',
        ]);

        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->geloeschtAm($ware));
    }

    public function testGetAufLoeschenIstNichtErlaubt(): void
    {
        $client = $this->admin();
        $ware = WareFactory::createOne();

        $client->request('GET', $this->url($ware));

        self::assertResponseStatusCodeSame(405);
    }

    public function testGesperrteWareNichtLoeschbar(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        $ware = WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:30:00'))->create();

        $this->loeschenUeberListe($client, $ware);

        self::assertResponseRedirects('/admin/waren', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-danger', 'reserviert');
        self::assertSelectorTextContains('#flash-meldungen .alert-danger', '15.06.2026 10:30');
        self::assertNull($this->geloeschtAm($ware));
    }

    public function testVerkaufteNichtLoeschbar(): void
    {
        $client = $this->admin();
        $ware = WareFactory::new()->verkauft()->create();
        $token = $this->tokenAusListe($client);

        $client->request('POST', $this->url($ware), ['_csrf_token' => $token]);

        self::assertResponseRedirects('/admin/waren', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-danger',
            'Verkaufte Waren können nicht gelöscht werden.',
        );
        self::assertNull($this->geloeschtAm($ware));
    }

    public function testGeloeschteWare404(): void
    {
        $client = $this->admin();
        $token = $this->tokenAusListe($client);
        $weg = WareFactory::new()->geloescht()->create();

        $client->request('POST', $this->url($weg), ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(404);
    }

    /** Legt eine freie Ware an, damit die Liste ein Löschformular (und damit ein Token) enthält. */
    private function tokenAusListe(KernelBrowser $client): string
    {
        WareFactory::createOne();
        $crawler = $client->request('GET', '/admin/waren');

        return (string) $crawler->filter('.modal input[name="_csrf_token"]')->first()->attr('value');
    }

    private function loeschenUeberListe(KernelBrowser $client, Ware $ware): void
    {
        $crawler = $client->request('GET', '/admin/waren');
        $form = $crawler->filter(sprintf('#loeschen-%s form', $ware->getId()->toRfc4122()))->form();
        $client->submit($form);
    }

    private function url(Ware $ware): string
    {
        return '/admin/waren/' . $ware->getId()->toRfc4122() . '/loeschen';
    }

    private function geloeschtAm(Ware $ware): ?\DateTimeImmutable
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(Ware::class, $ware->getId())?->getGeloeschtAm();
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private function admin(): KernelBrowser
    {
        $client = self::createClient();
        $this->adminEinloggen($client);

        return $client;
    }
}
