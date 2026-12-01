<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormularAntwort;
use App\Customer\PasswordChanger;
use App\Entity\Customer;
use App\Form\PasswortAendernType;
use App\Web\Customer\PasswortAendernFormular;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Die aktuelle Sitzung bleibt angemeldet (das Token wird mit dem neuen Hash gespeichert), andere Sitzungen
 * werden beim nächsten Request abgemeldet. Ein REMEMBERME-Cookie wird nicht neu ausgestellt.
 */
final class KontoPasswortController extends AbstractController
{
    use FormularAntwort;

    public function __construct(private readonly PasswordChanger $passwordChanger)
    {
    }

    #[Route(path: '/konto/passwort', name: 'web_konto_passwort', methods: ['GET', 'POST'])]
    public function passwort(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: PasswortAendernType::class, data: new PasswortAendernFormular());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $neuesPasswort = $form->getData()->newPassword;
            \assert($neuesPasswort !== null);
            $this->passwordChanger->change(customer: $customer, newPlainPassword: $neuesPasswort);
            $this->addFlash(type: 'success', message: 'Passwort geändert.');

            return $this->redirectToRoute(route: 'web_konto', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            view: 'web/customer/konto/passwort.html.twig',
            parameters: ['form' => $form],
            response: $this->formAntwort($form),
        );
    }
}
