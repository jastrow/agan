<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormResponseTrait;
use App\Customer\AccountDeleter;
use App\Entity\Customer;
use App\Form\DeleteAccountType;
use App\Web\Customer\DeleteAccountFormData;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Soft delete like `DELETE /api/v1/me`, then logout. The response of `logout()` is returned
 * (deletes the REMEMBERME cookie); the flash message is added only after the logout because that empties the session.
 */
final class DeleteAccountController extends AbstractController
{
    use FormResponseTrait;

    public function __construct(
        private readonly AccountDeleter $accountDeleter,
        private readonly Security $security,
    ) {
    }

    #[Route(path: '/account/delete', name: 'web_account_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: DeleteAccountType::class, data: new DeleteAccountFormData());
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
            view: 'web/customer/account/delete.html.twig',
            parameters: ['form' => $form],
            response: $this->formResponse($form),
        );
    }
}
