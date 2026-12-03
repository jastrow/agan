<?php

declare(strict_types=1);

namespace App\Controller\Web;

use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;

/** Turbo requires 422 for a rejected form. */
trait FormResponseTrait
{
    /**
     * @param FormInterface<mixed> $form
     */
    private function formResponse(FormInterface $form): Response
    {
        return new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }
}
