<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormResponseTrait;
use App\Customer\EmailNormalizer;
use App\Customer\Exception\CurrentPasswordInvalid;
use App\Customer\Exception\EmailAlreadyTaken;
use App\Customer\Exception\EmailChangeLimitExceeded;
use App\Customer\ProfileChange;
use App\Customer\ProfileUpdater;
use App\Entity\Customer;
use App\Form\ChangeEmailType;
use App\Form\ProfileType;
use App\Web\Customer\ChangeEmailFormData;
use App\Web\Customer\ProfileFormData;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** "My account": always the logged-in customer, no ID in the path (access via `access_control`). */
final class AccountController extends AbstractController
{
    use FormResponseTrait;

    public function __construct(private readonly ProfileUpdater $profileUpdater)
    {
    }

    #[Route(path: '/account', name: 'web_account', methods: ['GET'])]
    public function overview(#[CurrentUser] Customer $customer): Response
    {
        return $this->render(view: 'web/customer/account/overview.html.twig', parameters: ['customer' => $customer]);
    }

    #[Route(path: '/account/profile', name: 'web_account_profile', methods: ['GET', 'POST'])]
    public function profile(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: ProfileType::class, data: ProfileFormData::fromCustomer($customer));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->profileUpdater->update(customer: $customer, change: $form->getData()->toInput());
            $this->addFlash(type: 'success', message: 'Profil gespeichert.');

            return $this->redirectToRoute(route: 'web_account', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            view: 'web/customer/account/profile.html.twig',
            parameters: ['form' => $form],
            response: $this->formResponse($form),
        );
    }

    #[Route(path: '/account/email', name: 'web_account_email', methods: ['GET', 'POST'])]
    public function email(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: ChangeEmailType::class, data: new ChangeEmailFormData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();
            $input = $formData->toInput();
            \assert($input->email !== null);
            $newEmail = EmailNormalizer::normalize($input->email);

            if ($newEmail === $customer->getEmail()) {
                $form->get('email')->addError(new FormError('Das ist bereits deine E-Mail-Adresse.'));
            } elseif ($this->changeEmail(form: $form, customer: $customer, input: $input)) {
                $this->addFlash(
                    type: 'success',
                    message: \sprintf(
                        'Wir haben einen Bestätigungslink an %s gesendet. '
                            . 'Bis zur Bestätigung gilt deine bisherige E-Mail-Adresse.',
                        $newEmail,
                    ),
                );

                return $this->redirectToRoute(route: 'web_account', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render(
            view: 'web/customer/account/email.html.twig',
            parameters: ['form' => $form],
            response: $this->formResponse($form),
        );
    }

    /**
     * Maps domain exceptions to form errors.
     *
     * @param FormInterface<mixed> $form
     */
    private function changeEmail(FormInterface $form, Customer $customer, ProfileChange $input): bool
    {
        try {
            $this->profileUpdater->update(customer: $customer, change: $input);

            return true;
        } catch (CurrentPasswordInvalid $e) {
            $form->get(CurrentPasswordInvalid::FIELD)->addError(new FormError($e->getMessage()));
        } catch (EmailAlreadyTaken) {
            $form->get(EmailAlreadyTaken::FIELD)->addError(
                new FormError('Diese E-Mail-Adresse ist bereits vergeben.'),
            );
        } catch (EmailChangeLimitExceeded $e) {
            $form->addError(new FormError(\sprintf(
                'Zu viele E-Mail-Änderungen. Bitte versuche es in %d Minuten erneut.',
                max(1, (int) ceil($e->retryAfterSeconds / 60)),
            )));
        }

        return false;
    }
}
