<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormularAntwort;
use App\Customer\CustomerRegistration;
use App\Customer\EmailVerificationConfirmer;
use App\Customer\EmailVerificationPurpose;
use App\Customer\EmailVerificationSender;
use App\Customer\Exception\EmailAlreadyTaken;
use App\Customer\Exception\EmailVerificationFailed;
use App\Customer\Exception\EmailVerificationFailureReason;
use App\Customer\VerificationLink;
use App\Form\BestaetigungErneutSendenType;
use App\Form\RegistrierungType;
use App\Web\Customer\BestaetigungErneutSendenFormular;
use App\Web\Customer\RegistrierungFormular;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrierungController extends AbstractController
{
    use FormularAntwort;

    public function __construct(
        private readonly CustomerRegistration $customerRegistration,
        private readonly EmailVerificationConfirmer $emailVerificationConfirmer,
        private readonly EmailVerificationSender $emailVerificationSender,
    ) {
    }

    #[Route(path: '/registrierung', name: 'web_registrierung', methods: ['GET', 'POST'])]
    #[RateLimit('registration', methods: ['POST'])]
    public function registrieren(Request $request): Response
    {
        if ($this->isGranted('IS_AUTHENTICATED')) {
            return $this->redirectToRoute('web_shop');
        }

        $form = $this->createForm(type: RegistrierungType::class, data: new RegistrierungFormular());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formular = $form->getData();
            try {
                $this->customerRegistration->register($formular->zuEingabe());
                $this->addFlash(
                    type: 'success',
                    message: 'Registrierung erfolgreich. Wir haben dir eine Bestätigungsmail gesendet; '
                        . 'bitte bestätige deine E-Mail-Adresse über den Link in der Mail.',
                );

                return $this->redirectToRoute(route: 'web_login', status: Response::HTTP_SEE_OTHER);
            } catch (EmailAlreadyTaken) {
                $this->feldFehler(form: $form, feld: 'email', text: 'Diese E-Mail-Adresse ist bereits vergeben.');
            }
        }

        return $this->render(
            view: 'web/customer/registrierung.html.twig',
            parameters: ['form' => $form],
            response: $this->formAntwort($form),
        );
    }

    /**
     * Keine Defaults/Requirements: Link-Parameter (und ihre Signatur) prüft `EmailVerificationConfirmer`.
     */
    #[Route(path: '/registrierung/bestaetigen', name: 'web_email_verification', methods: ['GET'])]
    public function bestaetigen(Request $request): Response
    {
        $link = new VerificationLink(
            id: $request->query->getString('id'),
            purpose: $request->query->getString('purpose'),
            nonce: $request->query->getString('nonce'),
            expires: $request->query->getString('expires'),
            token: $request->query->getString('token'),
            signature: $request->query->getString('signature'),
        );

        try {
            $purpose = $this->emailVerificationConfirmer->confirm($link);
        } catch (EmailVerificationFailed $e) {
            return $this->render(
                view: 'web/customer/bestaetigung_fehlgeschlagen.html.twig',
                parameters: ['text' => $this->fehlertext($e->reason())],
                response: new Response(status: Response::HTTP_BAD_REQUEST),
            );
        }

        if ($purpose === EmailVerificationPurpose::EmailChange && $this->isGranted('IS_AUTHENTICATED')) {
            $this->addFlash(type: 'success', message: 'Neue E-Mail-Adresse bestätigt.');

            return $this->redirectToRoute(route: 'web_konto', status: Response::HTTP_SEE_OTHER);
        }

        $this->addFlash(type: 'success', message: match ($purpose) {
            EmailVerificationPurpose::Registration
                => 'Deine E-Mail-Adresse wurde bestätigt. Du kannst dich jetzt anmelden.',
            EmailVerificationPurpose::EmailChange
                => 'Deine neue E-Mail-Adresse wurde bestätigt. Bitte melde dich mit ihr an.',
        });

        return $this->redirectToRoute(route: 'web_login', status: Response::HTTP_SEE_OTHER);
    }

    #[Route(
        path: '/registrierung/bestaetigung-erneut-senden',
        name: 'web_bestaetigung_erneut_senden',
        methods: ['GET', 'POST'],
    )]
    #[RateLimit('verification_resend', methods: ['POST'])]
    public function erneutSenden(Request $request): Response
    {
        $form = $this->createForm(
            type: BestaetigungErneutSendenType::class,
            data: new BestaetigungErneutSendenFormular(),
        );
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formular = $form->getData();
            \assert($formular->email !== null);
            $this->emailVerificationSender->resend($formular->email);
            $this->addFlash(
                type: 'success',
                message: 'Falls ein unbestätigtes Konto mit dieser E-Mail-Adresse existiert, '
                    . 'haben wir eine Bestätigungsmail gesendet.',
            );

            return $this->redirectToRoute(route: 'web_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            view: 'web/customer/bestaetigung_erneut_senden.html.twig',
            parameters: ['form' => $form],
            response: $this->formAntwort($form),
        );
    }

    private function fehlertext(EmailVerificationFailureReason $grund): string
    {
        return match ($grund) {
            EmailVerificationFailureReason::InvalidLink => 'Der Bestätigungslink ist ungültig.',
            EmailVerificationFailureReason::ExpiredLink => 'Der Bestätigungslink ist abgelaufen.',
            EmailVerificationFailureReason::SupersededLink => 'Der Bestätigungslink ist nicht mehr gültig.',
            EmailVerificationFailureReason::AccountDeleted => 'Das Konto existiert nicht mehr.',
            EmailVerificationFailureReason::EmailAlreadyTaken
                => 'Die E-Mail-Adresse gehört inzwischen zu einem anderen Konto.',
        };
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function feldFehler(FormInterface $form, string $feld, string $text): void
    {
        $form->get($feld)->addError(new FormError($text));
    }
}
