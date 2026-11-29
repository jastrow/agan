<?php

declare(strict_types=1);

namespace App\Controller\Web;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StartseiteController extends AbstractController
{
    #[Route('/', name: 'web_startseite', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('web/startseite.html.twig');
    }
}
