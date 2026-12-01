<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormularAntwort;
use App\Customer\AccountDeleter;
use App\Entity\Customer;
use App\Form\KontoLoeschenType;
use App\Web\Customer\KontoLoeschenFormular;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Soft Delete wie `DELETE /api/v1/me`, danach Logout. Die Antwort von `logout()` wird zurückgegeben
 * (löscht das REMEMBERME-Cookie); der Flash-Hinweis kommt erst nach dem Logout, weil dieser die Session leert.
 */
final class KontoLoeschenController extends AbstractController
{
    use FormularAntwort;

    public function __construct(
        private readonly AccountDeleter $accountDeleter,
        private readonly Security $security,
    ) {
    }

    #[Route(path: '/konto/loeschen', name: 'web_konto_loeschen', methods: ['GET', 'POST'])]
    public function loeschen(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: KontoLoeschenType::class, data: new KontoLoeschenFormular());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->accountDeleter->delete($customer);
            $response = $this->security->logout(validateCsrfToken: false)
                ?? $this->redirectToRoute(route: 'web_shop');
            $this->addFlash(type: 'success', message: 'Konto gelöscht.');
            $response->setStatusCode(Response::HTTP_SEE_OTHER);

            return $response;
        }

        return $this->render(
            view: 'web/customer/konto/loeschen.html.twig',
            parameters: ['form' => $form],
            response: $this->formAntwort($form),
        );
    }
}
