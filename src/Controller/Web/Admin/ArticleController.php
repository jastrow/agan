<?php

declare(strict_types=1);

namespace App\Controller\Web\Admin;

use App\Article\ArticleReserved;
use App\Article\ArticleSold;
use App\Article\Maintenance\ArticleMaintenance;
use App\Article\MasterDataDeleted;
use App\Entity\Article;
use App\Entity\ProductAttribute;
use App\Entity\ProductVersion;
use App\Form\ArticleType;
use App\Repository\ArticleRepository;
use App\Repository\ColorRepository;
use App\Repository\ProductVersionRepository;
use App\Web\Admin\ArticleFormData;
use App\Web\Admin\ArticleFormErrors;
use App\Web\PageSelection;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[Route(path: '/admin/articles', name: 'admin_articles_')]
final class ArticleController extends AbstractController
{
    public function __construct(
        private readonly ArticleMaintenance $articleMaintenance,
        private readonly ArticleRepository $articleRepository,
        private readonly ProductVersionRepository $versionRepository,
        private readonly ColorRepository $colorRepository,
        private readonly ArticleFormErrors $formErrors,
    ) {
    }

    #[Route(path: '', name: 'list', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $pageSelection = PageSelection::fromRequest($request);
        $deleted = $request->query->getBoolean('deleted');
        $page = $this->articleRepository->findPage(
            page: $pageSelection->page,
            limit: $pageSelection->limit,
            deleted: $deleted,
            sold: null,
        );

        return $this->render(view: 'admin/article/list.html.twig', parameters: [
            'articles' => $page->items,
            'deleted' => $deleted,
            'page' => $pageSelection->page,
            'pages' => $pageSelection->pageCount($page->total),
        ]);
    }

    #[Route(path: '/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $versionParam = $request->query->getString('productVersion');
        $productVersion = Uuid::isValid($versionParam)
            ? $this->versionRepository->findActive(Uuid::fromString($versionParam))
            : null;
        if ($productVersion === null) {
            return $this->render(view: 'admin/article/select_version.html.twig', parameters: [
                'versions' => $this->versionChoices(),
                'unknown' => $versionParam !== '',
            ]);
        }

        $versionId = $productVersion->getId()->toRfc4122();
        $form = $this->createForm(type: ArticleType::class, data: new ArticleFormData(), options: [
            'version_label' => $this->versionLabel($productVersion),
            'version_id' => $versionId,
            'colors' => $this->colorChoices(null),
            'attributes' => $this->attributes(productVersion: $productVersion, article: null),
            'with_revision' => false,
            'action' => $this->generateUrl(route: 'admin_articles_new', parameters: ['productVersion' => $versionId]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();
            $input = $formData->toInput($versionId);
            try {
                $this->articleMaintenance->create($input);
                $this->addFlash(type: 'success', message: 'Ware angelegt.');

                return $this->redirectToRoute(route: 'admin_articles_list', status: Response::HTTP_SEE_OTHER);
            } catch (ValidationFailedException $e) {
                $this->formErrors->mapToForm(form: $form, violations: $e->getViolations(), input: $input);
            } catch (MasterDataDeleted $e) {
                $this->formErrors->mapToForm(form: $form, violations: $e->violations(), input: $input);
            }
        }

        return $this->render(view: 'admin/article/form.html.twig', parameters: [
            'form' => $form,
            'title' => 'Neue Ware',
            'conflict' => false,
            'article' => null,
        ]);
    }

    #[Route(
        path: '/{id}/edit',
        name: 'edit',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function edit(Uuid $id, Request $request): Response
    {
        $article = $this->articleRepository->findActiveWithDetails($id);
        if ($article === null) {
            throw new NotFoundHttpException('Ware nicht gefunden.');
        }
        if ($article->isSold()) {
            $this->addFlash(type: 'warning', message: 'Verkaufte Waren können nicht geändert werden.');

            return $this->redirectToRoute(route: 'admin_articles_list', status: Response::HTTP_SEE_OTHER);
        }

        $productVersion = $article->getProductVersion();
        $versionId = $productVersion->getId()->toRfc4122();
        $form = $this->createForm(type: ArticleType::class, data: ArticleFormData::fromArticle($article), options: [
            'version_label' => $this->versionLabel($productVersion),
            'version_id' => $versionId,
            'colors' => $this->colorChoices($article),
            'attributes' => $this->attributes(productVersion: $productVersion, article: $article),
            'with_revision' => true,
        ]);
        $form->handleRequest($request);

        $conflict = false;
        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();
            $input = $formData->toInput($versionId);
            try {
                $this->articleMaintenance->update(
                    article: $article,
                    input: $input,
                    revision: (int) $formData->revision,
                );
                $this->addFlash(type: 'success', message: 'Ware gespeichert.');

                return $this->redirectToRoute(route: 'admin_articles_list', status: Response::HTTP_SEE_OTHER);
            } catch (ValidationFailedException $e) {
                $this->formErrors->mapToForm(form: $form, violations: $e->getViolations(), input: $input);
            } catch (MasterDataDeleted $e) {
                $this->formErrors->mapToForm(form: $form, violations: $e->violations(), input: $input);
            } catch (ArticleReserved $e) {
                $form->get('price')->addError(new FormError(\sprintf(
                    'Die Ware ist durch eine laufende Bestellung reserviert (bis %s Uhr). '
                    . 'Der Preis kann nicht geändert werden.',
                    $e->reservedUntil->format('d.m.Y H:i'),
                )));
            } catch (ArticleSold) {
                $form->addError(new FormError('Verkaufte Waren können nicht geändert werden.'));
            } catch (OptimisticLockException) {
                $conflict = true;
                $form->addError(new FormError(
                    'Die Ware wurde zwischenzeitlich geändert. Bitte das Formular neu laden.',
                ));
            }
        }

        return $this->render(view: 'admin/article/form.html.twig', parameters: [
            'form' => $form,
            'title' => 'Ware bearbeiten',
            'conflict' => $conflict,
            'article' => $article,
        ]);
    }

    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function delete(Uuid $id, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(id: 'article_delete', token: $request->getPayload()->getString('_csrf_token'))) {
            throw new AccessDeniedHttpException('Ungültiges CSRF-Token.');
        }

        $article = $this->articleRepository->findActiveWithDetails($id);
        if ($article === null) {
            throw new NotFoundHttpException('Ware nicht gefunden.');
        }

        try {
            $this->articleMaintenance->delete($article);
            $this->addFlash(type: 'success', message: 'Ware gelöscht.');
        } catch (ArticleSold) {
            $this->addFlash(type: 'danger', message: 'Verkaufte Waren können nicht gelöscht werden.');
        } catch (ArticleReserved $e) {
            $this->addFlash(type: 'danger', message: \sprintf(
                'Die Ware ist durch eine laufende Bestellung reserviert (bis %s Uhr) und kann nicht gelöscht werden.',
                $e->reservedUntil->format('d.m.Y H:i'),
            ));
        }

        return $this->redirectToRoute(route: 'admin_articles_list', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return array<string, string> Label => Id
     */
    private function versionChoices(): array
    {
        $choices = [];
        foreach ($this->versionRepository->findOptions() as $productVersion) {
            $choices[$this->versionLabel($productVersion)] = $productVersion->getId()->toRfc4122();
        }

        return $choices;
    }

    private function versionLabel(ProductVersion $productVersion): string
    {
        $productModel = $productVersion->getProductModel();

        return \sprintf(
            '%s %s %s',
            $productModel->getManufacturer()->getName(),
            $productModel->getName(),
            $productVersion->getName(),
        );
    }

    /**
     * Active colors, when editing additionally the current one (even if deleted).
     *
     * @return array<string, string> label => id
     */
    private function colorChoices(?Article $article): array
    {
        $colors = $this->colorRepository->findAllActive();
        if ($article !== null && !\in_array(needle: $article->getColor(), haystack: $colors, strict: true)) {
            $colors[] = $article->getColor();
        }

        $choices = [];
        foreach ($colors as $color) {
            $choices[$color->getName()] = $color->getId()->toRfc4122();
        }

        return $choices;
    }

    /**
     * Active attributes of the product type, when editing additionally those with an existing value
     * (even deleted ones).
     *
     * @return list<ProductAttribute>
     */
    private function attributes(ProductVersion $productVersion, ?Article $article): array
    {
        $byId = [];
        foreach ($productVersion->getProductModel()->getProductType()->getAttributes() as $productAttribute) {
            if (!$productAttribute->isDeleted()) {
                $byId[$productAttribute->getId()->toRfc4122()] = $productAttribute;
            }
        }
        foreach ($article?->getAttributeValues() ?? [] as $value) {
            $byId[$value->getProductAttribute()->getId()->toRfc4122()] = $value->getProductAttribute();
        }

        $list = array_values($byId);
        usort(
            array: $list,
            callback: static fn (
                ProductAttribute $a,
                ProductAttribute $b,
            ): int => [$a->getName(), $a->getId()->toRfc4122()]
                <=> [$b->getName(), $b->getId()->toRfc4122()],
        );

        return $list;
    }
}
