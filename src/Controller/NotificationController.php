<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Kişinin kendi bildirimleri (zil). Başkasının bildirimi 404. */
#[Route('/bildirimler')]
final class NotificationController extends AbstractController
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'app_notification_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('notification/index.html.twig', [
            'notifications' => $this->notifications->findForUser($user),
            'unread' => $this->notifications->countUnread($user),
        ]);
    }

    /** Zil rozetinin dakikada bir tazelenmesi için (unread_controller.js). */
    #[Route('/sayi', name: 'app_notification_count', methods: ['GET'])]
    public function count(#[CurrentUser] User $user): JsonResponse
    {
        $response = new JsonResponse(['unread' => $this->notifications->countUnread($user)]);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/tumunu-oku', name: 'app_notification_read_all', methods: ['POST'])]
    public function readAll(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        if ($this->isCsrfTokenValid('notification_read_all', (string) $request->request->get('_token'))) {
            $this->notifications->markAllRead($user, $this->clock->now());
        } else {
            $this->addFlash('error', 'Oturum süresi dolmuş olabilir. Sayfayı yenileyip tekrar deneyin.');
        }

        return $this->redirectToRoute('app_notification_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Bildirimi okundu yapar ve ilgili yere götürür: yorumun hizası, alt görev ya da stok kartı. */
    #[Route('/{id}', name: 'app_notification_open', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function open(int $id, #[CurrentUser] User $user): RedirectResponse
    {
        $notification = $this->notifications->findOneBy(['id' => $id, 'recipient' => $user]);
        if (!$notification instanceof Notification) {
            throw $this->createNotFoundException('Bildirim bulunamadı.');
        }

        $notification->markRead($this->clock->now());
        $this->em->flush();

        $comment = $notification->getComment();
        if (null !== $comment) {
            $page = null !== $comment->getSubTask()
                ? $this->generateUrl('app_subtask_show', ['id' => $comment->getSubTask()->getId()])
                : $this->generateUrl('app_task_show', ['id' => $comment->getTask()->getId()]);

            return $this->redirect($page.'#yorum-'.$comment->getId(), Response::HTTP_SEE_OTHER);
        }
        if (null !== $item = $notification->getStockItem()) {
            return $this->redirectToRoute('app_stock_show', ['code' => $item->getCode()], Response::HTTP_SEE_OTHER);
        }
        if (null !== $subTask = $notification->getSubTask()) {
            return $this->redirectToRoute('app_subtask_show', ['id' => $subTask->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_notification_index', [], Response::HTTP_SEE_OTHER);
    }
}
