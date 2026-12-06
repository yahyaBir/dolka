<?php

namespace App\Controller;

use App\Entity\SubTask;
use App\Entity\User;
use App\Exception\InsufficientStockException;
use App\Exception\TransitionNotAllowedException;
use App\Repository\TaskMaterialRepository;
use App\Service\SubTaskTransitioner;
use App\Util\Quantity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Malzemeli alt görevin onayı: yönetici her malzeme için gerçek kullanılan miktarı yazar (önerilen = planlanan).
 * Onay ve stok düşümü birlikte yapılır; stok yetmezse hiçbir şey değişmez ve eksikler gösterilir.
 */
#[IsGranted(User::ROLE_ADMIN)]
final class SubTaskApprovalController extends AbstractController
{
    #[Route('/alt-gorevler/{id}/onayla', name: 'app_subtask_approve', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function __invoke(Request $request, SubTask $subTask, SubTaskTransitioner $transitioner, TaskMaterialRepository $repository, #[CurrentUser] User $user): Response
    {
        // Malzemesi yoksa ya da şu an onaylanamıyorsa ekran açılmaz; alt görev sayfasındaki düğmeler kullanılır.
        // POST her zaman servise gider: çift onay, eski sayfa gibi durumları o reddeder ve mesajı verir.
        if (!$request->isMethod('POST') && !$transitioner->requiresApprovalScreen($subTask)) {
            return $this->redirectToRoute('app_subtask_show', ['id' => $subTask->getId()], Response::HTTP_SEE_OTHER);
        }
        $materials = $repository->findPendingBySubTask($subTask);

        $values = [];
        foreach ($materials as $m) {
            $values[$m->getId()] = Quantity::format($m->getPlannedQuantity());
        }
        $errors = [];
        $shortages = [];

        if ($request->isMethod('POST')) {
            $posted = $request->request->all('used');
            $used = [];
            foreach ($posted as $id => $raw) {
                $raw = trim((string) $raw);
                $used[(int) $id] = $raw;
                if (isset($values[(int) $id])) {
                    $values[(int) $id] = $raw;
                }
            }

            if (!$this->isCsrfTokenValid('subtask_approve_'.$subTask->getId(), (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Oturum süresi dolmuş olabilir. Sayfayı yenileyip tekrar deneyin.');

                return $this->redirectToRoute('app_subtask_approve', ['id' => $subTask->getId()], Response::HTTP_SEE_OTHER);
            }

            // Gönderilen her satır servise gider (listede olmayan satırı "liste değişti" diye o reddeder);
            // bekleyen malzemelerin satırları burada alan hatasıyla doğrulanır.
            $units = [];
            foreach ($materials as $m) {
                $units[$m->getId()] = $m->getItem()->getUnit();
            }
            $quantities = [];
            foreach ($used as $id => $raw) {
                $quantity = Quantity::fromInput($raw);
                $unit = $units[$id] ?? null;
                if (null === $unit) {
                    $quantities[$id] = $quantity ?? '0';
                } elseif (null === $quantity) {
                    $errors[$id] = 'Geçerli bir miktar yazın (en fazla 3 ondalık hane).';
                } elseif (bccomp($quantity, '0', Quantity::SCALE) < 0) {
                    $errors[$id] = 'Miktar negatif olamaz.';
                } elseif (!$unit->allowsFraction() && !Quantity::isWhole($quantity)) {
                    $errors[$id] = sprintf('%s cinsinden miktar küsuratlı olamaz.', $unit->label());
                } else {
                    $quantities[$id] = $quantity;
                }
            }

            if ([] === $errors) {
                try {
                    $transitioner->apply($subTask, 'approve', $user, null, $quantities, $request->request->all('item'));
                    $this->addFlash('success', sprintf('"%s": tamamlandı, malzemeler stoktan düşüldü.', $subTask->getTitle()));

                    return $this->redirectToRoute('app_task_show', ['id' => $subTask->getTask()->getId()], Response::HTTP_SEE_OTHER);
                } catch (InsufficientStockException $e) {
                    $shortages = $e->getShortages();
                } catch (TransitionNotAllowedException $e) {
                    $this->addFlash('error', $e->getMessage());

                    return $this->redirectToRoute('app_subtask_show', ['id' => $subTask->getId()], Response::HTTP_SEE_OTHER);
                }
            }
        }

        return $this->render('subtask/approve.html.twig', [
            'subtask' => $subTask,
            'materials' => $materials,
            'values' => $values,
            'errors' => $errors,
            'shortages' => $shortages,
        ], new Response(null, [] === $errors && [] === $shortages ? 200 : 422));
    }
}
