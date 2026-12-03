<?php

declare(strict_types=1);

namespace App\Controller\Web\Customer;

use App\Controller\Web\FormResponseTrait;
use App\Customer\Exception\PasswordResetFailed;
use App\Customer\Exception\PasswordResetFailureReason;
use App\Customer\PasswordResetConfirmer;
use App\Customer\PasswordResetRequester;
use App\Form\ForgotPasswordType;
use App\Form\ResetPasswordType;
use App\Web\Customer\ForgotPasswordFormData;
use App\Web\Customer\ResetPasswordFormData;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;

final class PasswordResetController extends AbstractController
{
    use FormResponseTrait;
    use ResetPasswordControllerTrait;

    public function __construct(
        private readonly PasswordResetRequester $passwordResetRequester,
        private readonly PasswordResetConfirmer $passwordResetConfirmer,
    ) {
    }

    #[Route(path: '/passwort-vergessen', name: 'web_forgot_password', methods: ['GET', 'POST'])]
    #[RateLimit('password_reset_request', methods: ['POST'])]
    public function forget(Request $request): Response
    {
        $form = $this->createForm(type: ForgotPasswordType::class, data: new ForgotPasswordFormData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();
            \assert($formData->email !== null);
            $this->passwordResetRequester->request($formData->email);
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
            response: $this->formResponse($form),
        );
    }

    /**
     * Name and path are the mail link (`PasswordResetRequester`); no defaults/requirements.
     * The token from the link moves into the session, the URL is then served without the token.
     */
    #[Route(path: '/passwort-zuruecksetzen', name: 'web_password_reset', methods: ['GET', 'POST'])]
    public function reset(Request $request): Response
    {
        $tokenFromUrl = $request->query->get('token');
        if (\is_string($tokenFromUrl) && $tokenFromUrl !== '') {
            $this->storeTokenInSession($tokenFromUrl);

            return $this->redirectToRoute('web_password_reset');
        }

        $token = $this->getTokenFromSession();
        if ($token === null) {
            return $this->failed(PasswordResetFailureReason::InvalidToken);
        }

        $form = $this->createForm(type: ResetPasswordType::class, data: new ResetPasswordFormData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();
            \assert($formData->password !== null);
            try {
                $this->passwordResetConfirmer->confirm(resetToken: $token, newPlainPassword: $formData->password);
            } catch (PasswordResetFailed $e) {
                $this->cleanSessionAfterReset();

                return $this->failed($e->reason());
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
            response: $this->formResponse($form),
        );
    }

    private function failed(PasswordResetFailureReason $reason): Response
    {
        return $this->render(
            view: 'web/customer/passwort_zuruecksetzen_fehlgeschlagen.html.twig',
            parameters: ['text' => match ($reason) {
                PasswordResetFailureReason::InvalidToken => 'Der Link zum Zurücksetzen ist ungültig.',
                PasswordResetFailureReason::ExpiredToken => 'Der Link zum Zurücksetzen ist abgelaufen.',
            }],
            response: new Response(status: Response::HTTP_BAD_REQUEST),
        );
    }
}
