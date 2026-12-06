<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\StockCount;
use App\Entity\User;
use App\Repository\CategoryRepository;
use App\Repository\StockCountRepository;
use App\Service\StockCountService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Stok sayımı: başlat → sayılanları gir (kör sayım) → onayla veya iptal et. */
#[Route('/stok/sayimlar')]
#[IsGranted(User::ROLE_DEPO)]
final class StockCountController extends AbstractController
{
    public function __construct(
        private readonly StockCountRepository $counts,
        private readonly StockCountService $service,
    ) {
    }

    #[Route('', name: 'app_count_index', methods: ['GET', 'POST'])]
    public function index(Request $request, CategoryRepository $categories, #[CurrentUser] User $user): Response
    {
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('count_open', (string) $request->request->get('_token'))) {
                $error = 'Oturum süresi dolmuş olabilir, tekrar deneyin.';
            } else {
                $categoryId = (string) $request->request->get('kategori');
                $category = ctype_digit($categoryId) ? $categories->find((int) $categoryId) : null;
                try {
                    $count = $this->service->open($user, $category, (string) $request->request->get('note'));
                    $this->addFlash('success', sprintf('Sayım #%d başlatıldı (%d kart).', $count->getId(), $count->getLines()->count()));

                    return $this->redirectToRoute('app_count_show', ['id' => $count->getId()], Response::HTTP_SEE_OTHER);
                } catch (\InvalidArgumentException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        return $this->render('stock/count/index.html.twig', [
            'counts' => $this->counts->findForList(),
            'categories' => $categories->findBy(['active' => true], ['name' => 'ASC']),
            'error' => $error,
        ], new Response(null, null === $error ? 200 : 422));
    }

    #[Route('/{id}', name: 'app_count_show', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function show(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $count = $this->find($id);
        $errors = [];
        $values = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('count_'.$id, (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Oturum süresi dolmuş olabilir, tekrar deneyin.');
            } else {
                try {
                    $values = array_map('strval', (array) $request->request->all('counted'));
                    $errors = $this->service->record($count, $values, $user);
                    if ([] === $errors) {
                        $this->addFlash('success', sprintf('Kaydedildi: %d / %d kart sayıldı.', $count->countedLines(), $count->getLines()->count()));

                        return $this->redirectToRoute('app_count_show', ['id' => $id], Response::HTTP_SEE_OTHER);
                    }
                } catch (\InvalidArgumentException $e) {
                    $this->addFlash('error', $e->getMessage());

                    return $this->redirectToRoute('app_count_show', ['id' => $id], Response::HTTP_SEE_OTHER);
                }
            }
        }

        return $this->render('stock/count/show.html.twig', [
            'count' => $count,
            'errors' => $errors,
            'values' => $values,
        ], new Response(null, [] === $errors ? 200 : 422));
    }

    #[Route('/{id}/onayla', name: 'app_count_complete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function complete(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $count = $this->find($id);
        if ($this->isCsrfTokenValid('count_close_'.$id, (string) $request->request->get('_token'))) {
            try {
                $applied = $this->service->complete($count, $user);
                $this->addFlash('success', sprintf('Sayım #%d onaylandı; %d kartın miktarı düzeltildi.', $id, $applied));
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_count_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/iptal', name: 'app_count_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $count = $this->find($id);
        if ($this->isCsrfTokenValid('count_close_'.$id, (string) $request->request->get('_token'))) {
            try {
                $this->service->cancel($count, $user);
                $this->addFlash('success', sprintf('Sayım #%d iptal edildi; stoğa dokunulmadı.', $id));
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->redirectToRoute('app_count_index', [], Response::HTTP_SEE_OTHER);
    }

    private function find(int $id): StockCount
    {
        return $this->counts->findWithLines($id) ?? throw new NotFoundHttpException('Sayım bulunamadı.');
    }
}
