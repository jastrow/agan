<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormularAntwort;
use App\Customer\EmailNormalizer;
use App\Customer\Exception\CurrentPasswordInvalid;
use App\Customer\Exception\EmailAlreadyTaken;
use App\Customer\Exception\EmailChangeLimitExceeded;
use App\Customer\ProfileChange;
use App\Customer\ProfileUpdater;
use App\Entity\Customer;
use App\Form\EmailAendernType;
use App\Form\ProfilType;
use App\Web\Customer\EmailAendernFormular;
use App\Web\Customer\ProfilFormular;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * „Mein Konto“: immer der angemeldete Customer, keine ID im Pfad (Zugriff per `access_control`).
 */
final class KontoController extends AbstractController
{
    use FormularAntwort;

    public function __construct(private readonly ProfileUpdater $profileUpdater)
    {
    }

    #[Route(path: '/konto', name: 'web_konto', methods: ['GET'])]
    public function uebersicht(#[CurrentUser] Customer $customer): Response
    {
        return $this->render(view: 'web/customer/konto/uebersicht.html.twig', parameters: ['customer' => $customer]);
    }

    #[Route(path: '/konto/profil', name: 'web_konto_profil', methods: ['GET', 'POST'])]
    public function profil(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: ProfilType::class, data: ProfilFormular::ausCustomer($customer));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->profileUpdater->update(customer: $customer, change: $form->getData()->zuEingabe());
            $this->addFlash(type: 'success', message: 'Profil gespeichert.');

            return $this->redirectToRoute(route: 'web_konto', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            view: 'web/customer/konto/profil.html.twig',
            parameters: ['form' => $form],
            response: $this->formAntwort($form),
        );
    }

    #[Route(path: '/konto/email', name: 'web_konto_email', methods: ['GET', 'POST'])]
    public function email(Request $request, #[CurrentUser] Customer $customer): Response
    {
        $form = $this->createForm(type: EmailAendernType::class, data: new EmailAendernFormular());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formular = $form->getData();
            $eingabe = $formular->zuEingabe();
            \assert($eingabe->email !== null);
            $neueEmail = EmailNormalizer::normalize($eingabe->email);

            if ($neueEmail === $customer->getEmail()) {
                $form->get('email')->addError(new FormError('Das ist bereits deine E-Mail-Adresse.'));
            } elseif ($this->emailAendern(form: $form, customer: $customer, eingabe: $eingabe)) {
                $this->addFlash(
                    type: 'success',
                    message: \sprintf(
                        'Wir haben einen Bestätigungslink an %s gesendet. '
                            . 'Bis zur Bestätigung gilt deine bisherige E-Mail-Adresse.',
                        $neueEmail,
                    ),
                );

                return $this->redirectToRoute(route: 'web_konto', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render(
            view: 'web/customer/konto/email.html.twig',
            parameters: ['form' => $form],
            response: $this->formAntwort($form),
        );
    }

    /**
     * Bildet Domänen-Exceptions auf Formularfehler ab.
     *
     * @param FormInterface<mixed> $form
     */
    private function emailAendern(FormInterface $form, Customer $customer, ProfileChange $eingabe): bool
    {
        try {
            $this->profileUpdater->update(customer: $customer, change: $eingabe);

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
