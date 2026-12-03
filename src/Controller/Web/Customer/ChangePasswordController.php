<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormResponseTrait;
use App\Customer\PasswordChanger;
use App\Entity\Customer;
use App\Form\ChangePasswordType;
use App\Web\Customer\ChangePasswordFormData;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The current session stays logged in (the token is stored with the new hash), other sessions
 * are logged out on the next request. A REMEMBERME cookie is not reissued.
 */
final class ChangePasswordController extends AbstractController
{
    use FormResponseTrait;

    public function __construct(private readonly PasswordChanger $passwordChanger)
    {
    }

    #[Route(path: '/account/password', name: 'web_account_password', methods: ['GET', 'POST'])]
    public function password(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: ChangePasswordType::class, data: new ChangePasswordFormData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newPassword = $form->getData()->newPassword;
            \assert($newPassword !== null);
            $this->passwordChanger->change(customer: $customer, newPlainPassword: $newPassword);
            $this->addFlash(type: 'success', message: 'Passwort geändert.');

            return $this->redirectToRoute(route: 'web_account', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            view: 'web/customer/account/password.html.twig',
            parameters: ['form' => $form],
            response: $this->formResponse($form),
        );
    }
}
