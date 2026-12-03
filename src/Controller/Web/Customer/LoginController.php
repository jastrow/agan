<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Web\Customer\LoginTarget;
use App\Web\LoginErrorMessage;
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
        LoginErrorMessage $loginErrorMessage,
    ): Response {
        if ($this->isGranted('IS_AUTHENTICATED')) {
            return $this->redirectToRoute('web_shop');
        }

        $target = LoginTarget::validate($request->query->getString('target'));
        if (null !== $target) {
            $this->saveTargetPath(session: $request->getSession(), firewallName: self::FIREWALL, uri: $target);
        }

        return $this->render(view: 'web/customer/login.html.twig', parameters: [
            'lastUsername' => $authenticationUtils->getLastUsername(),
            'errorMessage' => $loginErrorMessage->forError(
                error: $authenticationUtils->getLastAuthenticationError(),
                defaultText: 'E-Mail oder Passwort ist falsch.',
            ),
        ]);
    }
}
