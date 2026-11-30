<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Customer\Exception\PasswordResetFailed;
use App\Customer\Exception\PasswordResetFailureReason;
use App\Customer\PasswordResetConfirmer;
use App\Customer\PasswordResetRequester;
use App\Form\NeuesPasswortType;
use App\Form\PasswortVergessenType;
use App\Web\Customer\NeuesPasswortFormular;
use App\Web\Customer\PasswortVergessenFormular;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;

final class PasswortController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(
        private readonly PasswordResetRequester $passwordResetRequester,
        private readonly PasswordResetConfirmer $passwordResetConfirmer,
    ) {
    }

    #[Route(path: '/passwort-vergessen', name: 'web_passwort_vergessen', methods: ['GET', 'POST'])]
    #[RateLimit('password_reset_request', methods: ['POST'])]
    public function vergessen(Request $request): Response
    {
        $form = $this->createForm(type: PasswortVergessenType::class, data: new PasswortVergessenFormular());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formular = $form->getData();
            \assert($formular->email !== null);
            $this->passwordResetRequester->request($formular->email);
            $this->addFlash(
                type: 'success',
                message: 'Falls ein bestätigtes Konto mit dieser E-Mail-Adresse existiert, '
                    . 'haben wir eine Mail mit einem Link zum Zurücksetzen des Passworts gesendet.',
            );

            return $this->redirectToRoute(route: 'web_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            view: 'web/customer/passwort_vergessen.html.twig',
            parameters: ['form' => $form],
            response: new Response(
                status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
            ),
        );
    }

    /**
     * Name und Pfad sind der Mail-Link (`PasswordResetRequester`); keine Defaults/Requirements.
     * Der Token aus dem Link wandert in die Session, die URL wird danach ohne Token ausgeliefert.
     */
    #[Route(path: '/passwort-zuruecksetzen', name: 'web_password_reset', methods: ['GET', 'POST'])]
    public function zuruecksetzen(Request $request): Response
    {
        $tokenAusUrl = $request->query->get('token');
        if (\is_string($tokenAusUrl) && $tokenAusUrl !== '') {
            $this->storeTokenInSession($tokenAusUrl);

            return $this->redirectToRoute('web_password_reset');
        }

        $token = $this->getTokenFromSession();
        if ($token === null) {
            return $this->fehlgeschlagen(PasswordResetFailureReason::InvalidToken);
        }

        $form = $this->createForm(type: NeuesPasswortType::class, data: new NeuesPasswortFormular());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formular = $form->getData();
            \assert($formular->password !== null);
            try {
                $this->passwordResetConfirmer->confirm(resetToken: $token, newPlainPassword: $formular->password);
            } catch (PasswordResetFailed $e) {
                $this->cleanSessionAfterReset();

                return $this->fehlgeschlagen($e->reason());
            }
            $this->cleanSessionAfterReset();
            $this->addFlash(
                type: 'success',
                message: 'Dein Passwort wurde geändert. Du kannst dich jetzt anmelden.',
            );

            return $this->redirectToRoute(route: 'web_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            view: 'web/customer/passwort_zuruecksetzen.html.twig',
            parameters: ['form' => $form],
            response: new Response(
                status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK,
            ),
        );
    }

    private function fehlgeschlagen(PasswordResetFailureReason $grund): Response
    {
        return $this->render(
            view: 'web/customer/passwort_zuruecksetzen_fehlgeschlagen.html.twig',
            parameters: ['text' => match ($grund) {
                PasswordResetFailureReason::InvalidToken => 'Der Link zum Zurücksetzen ist ungültig.',
                PasswordResetFailureReason::ExpiredToken => 'Der Link zum Zurücksetzen ist abgelaufen.',
            }],
            response: new Response(status: Response::HTTP_BAD_REQUEST),
        );
    }
}
