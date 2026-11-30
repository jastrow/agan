<?php

declare(strict_types=1);

namespace App\Controller\Web\Admin;

use App\Web\LoginFehlermeldung;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class LoginController extends AbstractController
{
    #[Route(path: '/admin/login', name: 'admin_login', methods: ['GET', 'POST'])]
    public function __invoke(AuthenticationUtils $authenticationUtils, LoginFehlermeldung $fehlermeldung): Response
    {
        if ($this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('admin_waren_liste');
        }

        return $this->render(view: 'admin/login.html.twig', parameters: [
            'letzterBenutzername' => $authenticationUtils->getLastUsername(),
            'fehlermeldung' => $fehlermeldung->fuer(
                fehler: $authenticationUtils->getLastAuthenticationError(),
                standardText: 'Benutzername oder Passwort ist falsch.',
            ),
        ]);
    }
}
