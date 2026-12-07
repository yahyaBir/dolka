<?php

namespace App\Service;

use App\Entity\Comment;
use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Uygulama içi bildirimleri üretir. Şimdilik tek tür: yorumda anılma.
 * Bir kişi aynı yorum için en fazla bir kez bildirim alır (düzenlemede yeniden anılsa da); anan kişi kendine bildirim almaz.
 */
final class NotificationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly NotificationRepository $notifications,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param list<User> $users anılan kişiler (flush çağıranın işidir)
     * @param User       $actor anan kişi: yorumu yazan ya da düzenleyen (yönetici olabilir)
     */
    public function mentioned(Comment $comment, array $users, User $actor): void
    {
        $already = null === $comment->getId() ? [] : array_map(
            static fn (Notification $n) => $n->getRecipient()->getId(),
            $this->notifications->findBy(['comment' => $comment, 'type' => Notification::TYPE_MENTION]),
        );

        foreach ($users as $user) {
            if ($user === $actor || in_array($user->getId(), $already, true)) {
                continue;
            }
            $this->em->persist(new Notification($user, $actor, Notification::TYPE_MENTION, $comment, $this->clock->now()));
            $already[] = $user->getId();
        }
    }
}
