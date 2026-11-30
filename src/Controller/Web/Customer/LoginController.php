<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Web\Customer\Anmeldeziel;
use App\Web\LoginFehlermeldung;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

final class LoginController extends AbstractController
{
    use TargetPathTrait;

    private const string FIREWALL = 'main';

    #[Route(path: '/login', name: 'web_login', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        AuthenticationUtils $authenticationUtils,
        LoginFehlermeldung $fehlermeldung,
    ): Response {
        if ($this->isGranted('IS_AUTHENTICATED')) {
            return $this->redirectToRoute('web_shop');
        }

        $ziel = Anmeldeziel::pruefen($request->query->getString('ziel'));
        if (null !== $ziel) {
            $this->saveTargetPath(session: $request->getSession(), firewallName: self::FIREWALL, uri: $ziel);
        }

        return $this->render(view: 'web/customer/login.html.twig', parameters: [
            'letzterBenutzername' => $authenticationUtils->getLastUsername(),
            'fehlermeldung' => $fehlermeldung->fuer(
                fehler: $authenticationUtils->getLastAuthenticationError(),
                standardText: 'E-Mail oder Passwort ist falsch.',
            ),
        ]);
    }
}
