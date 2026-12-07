<?php

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Service\CommentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Görev / alt görev yorumları. Giriş yapmış herkes yazar (proje kapalı olsa da);
 * kendi yorumunu düzenler/siler, yönetici herkesinkini.
 */
final class CommentController extends AbstractController
{
    private const SESSION_EXPIRED = 'Oturum süresi dolmuş olabilir. Sayfayı yenileyip tekrar deneyin.';

    public function __construct(private readonly CommentService $comments)
    {
    }

    #[Route('/gorevler/{id}/yorumlar', name: 'app_comment_add_task', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addToTask(Request $request, Task $task, #[CurrentUser] User $user): RedirectResponse
    {
        return $this->add($request, $task, null, $user, $this->generateUrl('app_task_show', ['id' => $task->getId()]));
    }

    #[Route('/alt-gorevler/{id}/yorumlar', name: 'app_comment_add_subtask', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addToSubTask(Request $request, SubTask $subTask, #[CurrentUser] User $user): RedirectResponse
    {
        return $this->add($request, $subTask->getTask(), $subTask, $user, $this->generateUrl('app_subtask_show', ['id' => $subTask->getId()]));
    }

    #[Route('/yorumlar/{id}/duzenle', name: 'app_comment_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Comment $comment, #[CurrentUser] User $user): Response
    {
        $this->denyUnlessManageable($comment, $user);

        $body = $comment->getBody();
        $error = null;
        if ($request->isMethod('POST')) {
            $body = (string) $request->request->get('body');
            if (!$this->isCsrfTokenValid('comment_edit_'.$comment->getId(), (string) $request->request->get('_token'))) {
                $error = self::SESSION_EXPIRED;
            } elseif (null === $error = CommentService::validate($body)) {
                $this->comments->edit($comment, $body, $user);

                return $this->redirect($this->pageOf($comment).'#yorum-'.$comment->getId(), Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('comment/edit.html.twig', [
            'comment' => $comment,
            'body' => $body,
            'error' => $error,
            'back' => $this->pageOf($comment).'#yorum-'.$comment->getId(),
        ], new Response(null, null === $error ? 200 : 422));
    }

    #[Route('/yorumlar/{id}/sil', name: 'app_comment_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Request $request, Comment $comment, #[CurrentUser] User $user): RedirectResponse
    {
        $this->denyUnlessManageable($comment, $user);
        $back = $this->pageOf($comment).'#yorumlar';

        if (!$this->isCsrfTokenValid('comment_delete_'.$comment->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', self::SESSION_EXPIRED);
        } else {
            $this->comments->delete($comment);
            $this->addFlash('success', 'Yorum silindi.');
        }

        return $this->redirect($back, Response::HTTP_SEE_OTHER);
    }

    private function add(Request $request, Task $task, ?SubTask $subTask, User $user, string $page): RedirectResponse
    {
        if (!$this->isCsrfTokenValid('comment_add', (string) $request->request->get('_token'))) {
            $this->addFlash('error', self::SESSION_EXPIRED);

            return $this->redirect($page.'#yorumlar', Response::HTTP_SEE_OTHER);
        }

        $body = (string) $request->request->get('body');
        if (null !== $error = CommentService::validate($body)) {
            $this->addFlash('error', $error);

            return $this->redirect($page.'#yorumlar', Response::HTTP_SEE_OTHER);
        }

        $comment = $this->comments->add($task, $subTask, $user, $body);

        return $this->redirect($page.'#yorum-'.$comment->getId(), Response::HTTP_SEE_OTHER);
    }

    private function denyUnlessManageable(Comment $comment, User $user): void
    {
        if (!$comment->isOwnedBy($user) && !$this->isGranted(User::ROLE_ADMIN)) {
            throw $this->createAccessDeniedException('Bu yorumu yalnızca yazan kişi ya da yönetici değiştirebilir.');
        }
    }

    private function pageOf(Comment $comment): string
    {
        return null !== $comment->getSubTask()
            ? $this->generateUrl('app_subtask_show', ['id' => $comment->getSubTask()->getId()])
            : $this->generateUrl('app_task_show', ['id' => $comment->getTask()->getId()]);
    }
}
