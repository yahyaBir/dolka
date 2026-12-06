<?php

namespace App\Controller;

use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Form\SubTaskType;
use App\Repository\AttachmentRepository;
use App\Repository\CommentRepository;
use App\Repository\StatusChangeRepository;
use App\Repository\TaskMaterialRepository;
use App\Service\TaskStatusCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Alt görevler: herkes görür, yalnızca yönetici ekler/düzenler. Statü yalnızca işlem düğmeleriyle değişir. */
final class SubTaskController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/gorevler/{id}/alt-gorevler/yeni', name: 'app_subtask_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function new(Request $request, Task $task, TaskStatusCalculator $taskStatus): Response
    {
        $subTask = new SubTask($task);
        $form = $this->createForm(SubTaskType::class, $subTask, ['is_new' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($subTask);
            // Yeni "Yapılacak" alt görev, bitmiş görevi yeniden açabilir
            $taskStatus->refresh($task);
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" eklendi.', $subTask->getTitle()));

            return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('subtask/new.html.twig', ['form' => $form, 'task' => $task], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/alt-gorevler/{id}', name: 'app_subtask_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(SubTask $subTask, StatusChangeRepository $changes, TaskMaterialRepository $materials, AttachmentRepository $attachments, CommentRepository $comments): Response
    {
        return $this->render('subtask/show.html.twig', [
            'subtask' => $subTask,
            'history' => $changes->findForSubTask($subTask),
            'materials' => $materials->findBySubTask($subTask),
            'attachments' => $attachments->findForSubTask($subTask),
            'comments' => $comments->findForSubTask($subTask),
        ]);
    }

    #[Route('/alt-gorevler/{id}/duzenle', name: 'app_subtask_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function edit(Request $request, SubTask $subTask): Response
    {
        $form = $this->createForm(SubTaskType::class, $subTask);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" güncellendi.', $subTask->getTitle()));

            return $this->redirectToRoute('app_task_show', ['id' => $subTask->getTask()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('subtask/edit.html.twig', ['form' => $form, 'subtask' => $subTask], new Response(null, $form->isSubmitted() ? 422 : 200));
    }
}
