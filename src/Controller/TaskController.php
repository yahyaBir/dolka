<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\Task;
use App\Entity\User;
use App\Form\TaskType;
use App\Repository\ActivityLogRepository;
use App\Repository\AttachmentRepository;
use App\Repository\CommentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Görevler: herkes görür, yalnızca yönetici ekler/düzenler. Statü hesaplanır, elle değişmez. */
final class TaskController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/projeler/{code}/gorevler/yeni', name: 'app_task_new', requirements: ['code' => 'PRJ-\d{4}-\d{3,}'], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function new(Request $request, #[MapEntity(mapping: ['code' => 'code'])] Project $project, #[CurrentUser] User $user): Response
    {
        // Numara (#N) kurucuda verilir; form geçersizse flush edilmediği için kaybolmaz.
        $task = new Task($project, $user);
        $form = $this->createForm(TaskType::class, $task);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($task);
            $this->em->flush();
            $this->addFlash('success', sprintf('#%d %s eklendi.', $task->getNumber(), $task->getTitle()));

            return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('task/new.html.twig', ['form' => $form, 'project' => $project], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/gorevler/{id}', name: 'app_task_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Task $task, AttachmentRepository $attachments, CommentRepository $comments, ActivityLogRepository $activity): Response
    {
        return $this->render('task/show.html.twig', [
            'task' => $task,
            'attachments' => $attachments->findForTask($task),
            'comments' => $comments->findForTask($task),
            'activity' => $activity->findForTask($task),
        ]);
    }

    #[Route('/gorevler/{id}/duzenle', name: 'app_task_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function edit(Request $request, Task $task): Response
    {
        $form = $this->createForm(TaskType::class, $task);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('#%d %s güncellendi.', $task->getNumber(), $task->getTitle()));

            return $this->redirectToRoute('app_task_show', ['id' => $task->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('task/edit.html.twig', ['form' => $form, 'task' => $task], new Response(null, $form->isSubmitted() ? 422 : 200));
    }
}
