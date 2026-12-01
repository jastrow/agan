<?php

declare(strict_types=1);

namespace App\Controller\Web;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turbo verlangt für ein abgelehntes Formular 422.
 */
trait FormularAntwort
{
    /**
     * @param FormInterface<mixed> $form
     */
    private function formAntwort(FormInterface $form): Response
    {
        return new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }
}
