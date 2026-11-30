<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

final class FehlerseitenTemplateTest extends KernelTestCase
{
    public function test500TemplateRendertOhneSessionUndDb(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        $html = $twig->render(
            '@Twig/Exception/error500.html.twig',
            ['status_code' => 500, 'status_text' => 'Internal Server Error'],
        );

        self::assertStringContainsString('Interner Fehler', $html);
        self::assertStringContainsString('<html lang="de">', $html);
    }

    public function test403TemplateHatDeutschenText(): void
    {
        self::getContainer()->get(RequestStack::class)->push(Request::create('/admin/waren'));
        $twig = self::getContainer()->get(Environment::class);
        $html = $twig->render('@Twig/Exception/error403.html.twig', ['status_code' => 403]);

        self::assertStringContainsString('Zugriff verweigert', $html);
    }
}
