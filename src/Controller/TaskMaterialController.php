<?php

namespace App\Controller;

use App\Entity\StockItem;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\TaskMaterial;
use App\Entity\User;
use App\Form\TaskMaterialType;
use App\Repository\TaskMaterialRepository;
use App\Service\StockService;
use App\Util\Quantity;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Göreve malzeme ekleme / düzenleme / kaldırma (depocu ve yönetici). Stok burada değişmez;
 * düşüm alt görev onaylanınca, iade yeniden açılınca yapılır (SubTaskTransitioner → StockService).
 */
#[IsGranted(User::ROLE_DEPO)]
final class TaskMaterialController extends AbstractController
{
    private const LOCKED = 'Tamamlanmış ya da iptal edilmiş alt görevin malzemesi değiştirilemez.';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TaskMaterialRepository $materials,
    ) {
    }

    #[Route('/gorevler/{id}/malzemeler/yeni', name: 'app_task_material_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function new(Request $request, Task $task, ClockInterface $clock, #[CurrentUser] User $user): Response
    {
        if (null !== $closed = $this->projectClosed($task)) {
            return $closed;
        }

        $form = $this->createForm(TaskMaterialType::class, ['plannedQuantity' => '', 'note' => null], ['task' => $task]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $quantity = $this->validate($form, null)) {
            $data = $form->getData();
            $material = (new TaskMaterial($task, $data['item'], $data['subTask'], $quantity, $user, $clock->now()))->setNote($data['note']);
            $this->em->persist($material);
            $this->em->flush();
            $this->addFlash('success', sprintf('%s malzemelere eklendi.', $material->getItem()->getName()));

            return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('task_material/new.html.twig', ['form' => $form, 'task' => $task], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/malzemeler/{id}/duzenle', name: 'app_task_material_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, TaskMaterial $material): Response
    {
        $task = $material->getTask();
        if (null !== $closed = $this->projectClosed($task)) {
            return $closed;
        }
        if (!$material->isEditable()) {
            $this->addFlash('error', self::LOCKED);

            return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
        }

        $form = $this->createForm(TaskMaterialType::class, [
            'item' => $material->getItem(),
            'subTask' => $material->getSubTask(),
            'plannedQuantity' => Quantity::format($material->getPlannedQuantity()),
            'note' => $material->getNote(),
        ], ['task' => $task, 'current_item' => $material->getItem()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid() && null !== $quantity = $this->validate($form, $material)) {
            $data = $form->getData();
            $material->setItem($data['item'])->setSubTask($data['subTask'])->setPlannedQuantity($quantity)->setNote($data['note']);
            try {
                $this->em->flush();
            } catch (OptimisticLockException) {
                // Bu sırada malzeme onayda düşüldü ya da başkası değiştirdi; değişiklik yazılmadı.
                $this->addFlash('error', 'Malzeme siz düzenlerken değişti (örneğin alt görev onaylandı). Sayfayı yenileyip tekrar deneyin.');

                return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('success', sprintf('%s güncellendi.', $material->getItem()->getName()));

            return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('task_material/edit.html.twig', ['form' => $form, 'material' => $material, 'task' => $task], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/malzemeler/{id}/kaldir', name: 'app_task_material_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, TaskMaterial $material): Response
    {
        $task = $material->getTask();
        if (null !== $closed = $this->projectClosed($task)) {
            return $closed;
        }
        if (!$this->isCsrfTokenValid('task_material_delete_'.$material->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', $material->isEditable() ? 'Oturum süresi dolmuş olabilir. Sayfayı yenileyip tekrar deneyin.' : self::LOCKED);

            return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
        }

        // Satır kilitlenip taze okunur: aynı anda yapılan onay malzemeyi düştüyse silinmez
        // (silme sorgusu sürüm kontrol etmez; kilit olmadan düşülmüş malzeme silinebilirdi).
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $this->em->lock($material, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($material);
            if (!$material->isEditable()) {
                $connection->rollBack();
                $this->addFlash('error', self::LOCKED);

                return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
            }
            $task->removeMaterial($material);
            $this->em->remove($material);
            $this->em->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
        $this->addFlash('success', sprintf('%s malzemelerden kaldırıldı.', $material->getItem()->getName()));

        return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
    }

    /** Proje kapalıysa (tamamlandı/iptal/beklemede) malzeme değiştirilemez. */
    private function projectClosed(Task $task): ?Response
    {
        $status = $task->getProject()->getStatus();
        if ($status->isOpen()) {
            return null;
        }
        $this->addFlash('error', sprintf('Proje "%s" durumunda olduğu için malzeme değiştirilemez.', $status->label()));

        return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
    }

    /** Formun kurallarını uygular; geçerliyse saklama biçiminde miktarı, değilse null (hatalar forma eklenir). */
    private function validate(FormInterface $form, ?TaskMaterial $editing): ?string
    {
        $data = $form->getData();
        /** @var StockItem $item */
        $item = $data['item'];
        /** @var SubTask $subTask */
        $subTask = $data['subTask'];
        $ok = true;

        $quantity = Quantity::fromInput($data['plannedQuantity'] ?? '');
        if (null === $quantity) {
            $form->get('plannedQuantity')->addError(new FormError('Geçerli bir miktar yazın (en fazla 3 ondalık hane).'));
            $ok = false;
        } elseif (bccomp($quantity, '0', Quantity::SCALE) <= 0) {
            $form->get('plannedQuantity')->addError(new FormError('Miktar sıfırdan büyük olmalı.'));
            $ok = false;
        } elseif (bccomp($quantity, StockService::MAX_QUANTITY, Quantity::SCALE) > 0) {
            $form->get('plannedQuantity')->addError(new FormError('Miktar çok büyük.'));
            $ok = false;
        } elseif (!$item->getUnit()->allowsFraction() && !Quantity::isWhole($quantity)) {
            $form->get('plannedQuantity')->addError(new FormError(sprintf('%s cinsinden miktar küsuratlı olamaz.', $item->getUnit()->label())));
            $ok = false;
        }

        $existing = $this->materials->findOneBy(['subTask' => $subTask, 'item' => $item]);
        if (null !== $existing && $existing !== $editing) {
            $form->get('item')->addError(new FormError('Bu kart bu alt görevde zaten var; miktarını düzenleyin.'));
            $ok = false;
        }

        return $ok ? $quantity : null;
    }
}
