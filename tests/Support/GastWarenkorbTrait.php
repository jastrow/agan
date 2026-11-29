<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Ware;
use App\Warenkorb\SessionWarenkorb;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;

/**
 * Füllt den Session-Warenkorb eines Gasts direkt in der Session des Test-Browsers und liest ihn zurück.
 */
trait GastWarenkorbTrait
{
    /**
     * @param list<Ware> $waren
     * @param array<string, int> $snapshots Preis-Snapshot je Ware-Id (RFC 4122); Standard: aktueller Preis
     */
    private function gastWarenkorbFuellen(KernelBrowser $client, array $waren, array $snapshots = []): void
    {
        $session = $this->sessionFactory()->createSession();
        $eintraege = [];
        foreach ($waren as $ware) {
            $id = $ware->getId()->toRfc4122();
            $eintraege[] = [
                'wareId' => $id,
                'preisSnapshot' => $snapshots[$id] ?? $ware->getPreis(),
                'hinzugefuegtAm' => (new \DateTimeImmutable('2026-06-15 10:00:00'))->format(\DATE_ATOM),
            ];
        }
        $session->set(SessionWarenkorb::SESSION_KEY, $eintraege);
        $session->save();
        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    /**
     * @return list<string> Ware-Ids (RFC 4122) in Reihenfolge
     */
    private function gastWarenkorbWareIds(KernelBrowser $client): array
    {
        $session = $this->sessionFactory()->createSession();
        $name = $session->getName();
        $cookie = $client->getCookieJar()->get($name);
        if ($cookie === null) {
            return [];
        }
        $session->setId($cookie->getValue());
        $session->start();
        $roh = $session->get(SessionWarenkorb::SESSION_KEY, []);
        $ids = [];
        foreach (\is_array($roh) ? $roh : [] as $eintrag) {
            if (\is_array($eintrag) && \is_string($eintrag['wareId'] ?? null)) {
                $ids[] = $eintrag['wareId'];
            }
        }

        return $ids;
    }

    private function sessionFactory(): SessionFactoryInterface
    {
        $factory = self::getContainer()->get('session.factory');
        self::assertInstanceOf(SessionFactoryInterface::class, $factory);

        return $factory;
    }
}
