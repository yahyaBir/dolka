<?php

namespace App\Doctrine;

use App\Entity\Notification;
use App\Entity\StatusChange;
use App\Entity\StockMovement;
use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\WorkStatus;
use App\Util\Quantity;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * İş akışı bildirimlerini tek yerden üretir (yorumda anılma ayrı: NotificationService).
 * - Alt görev oturum açmış biri tarafından birine atanınca → o kişiye (konsol/sistem atamaları bildirmez).
 * - Kontrole gönderilince → aktif yöneticilere.
 * - Onaylanınca / geri gönderilince → sorumluya (geri gönderme notuyla).
 * - Stok hareketi kartı kritik seviyeye (ya da altına) indirince → depo sorumlularına (yoksa yöneticilere).
 * İşlemi yapan kişi kendine bildirim almaz.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class NotificationRecorder
{
    public function __construct(
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $actor = $this->security->getUser();
        $actor = $actor instanceof User ? $actor : null;
        $now = $this->clock->now();
        $made = [];

        foreach ($uow->getScheduledEntityInsertions() as $e) {
            if ($e instanceof SubTask && null !== $e->getAssignee() && null !== $actor) {
                $made[] = [$e->getAssignee(), $actor, Notification::TYPE_ASSIGNED, $e, null, null];
            } elseif ($e instanceof StatusChange) {
                array_push($made, ...$this->forStatus($em, $e));
            } elseif ($e instanceof StockMovement && self::crossedCritical($e)) {
                foreach ($this->stockKeepers($em) as $keeper) {
                    $made[] = [$keeper, $e->getUser(), Notification::TYPE_CRITICAL_STOCK, null, $e->getItem(), null];
                }
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $e) {
            if ($e instanceof SubTask && null !== $actor && isset($uow->getEntityChangeSet($e)['assignee']) && null !== $e->getAssignee()
                && $e->getAssignee() !== $uow->getEntityChangeSet($e)['assignee'][0]) {
                $made[] = [$e->getAssignee(), $actor, Notification::TYPE_ASSIGNED, $e, null, null];
            }
        }

        $meta = $em->getClassMetadata(Notification::class);
        foreach ($made as [$recipient, $by, $type, $subTask, $item, $note]) {
            $by ??= $actor;
            if (null !== $by && $recipient->getId() === $by->getId()) {
                continue;
            }
            if (!$recipient->isActive()) {
                continue;
            }
            $notification = new Notification($recipient, self::managed($em, $by), $type, null, $now, $subTask, $item, $note);
            $em->persist($notification);
            $uow->computeChangeSet($meta, $notification);
        }
    }

    /** @return list<array{User, ?User, string, SubTask, null, ?string}> */
    private function forStatus(EntityManagerInterface $em, StatusChange $change): array
    {
        $sub = $change->getSubTask();
        $by = $change->getUser();

        if (WorkStatus::Review === $change->getToStatus()) {
            return array_map(static fn (User $admin) => [$admin, $by, Notification::TYPE_REVIEW, $sub, null, null], $this->admins($em));
        }
        if (WorkStatus::Review === $change->getFromStatus() && null !== $sub->getAssignee()) {
            return match ($change->getToStatus()) {
                WorkStatus::Done => [[$sub->getAssignee(), $by, Notification::TYPE_APPROVED, $sub, null, null]],
                WorkStatus::InProgress => [[$sub->getAssignee(), $by, Notification::TYPE_RETURNED, $sub, null, $change->getNote()]],
                default => [],
            };
        }

        return [];
    }

    private static function crossedCritical(StockMovement $m): bool
    {
        $critical = $m->getItem()->getCriticalLevel();

        return null !== $critical && $m->getItem()->isActive()
            && bccomp($m->getQuantityBefore(), $critical, Quantity::SCALE) > 0
            && bccomp($m->getQuantityAfter(), $critical, Quantity::SCALE) <= 0;
    }

    /** @return list<User> */
    private function admins(EntityManagerInterface $em): array
    {
        return array_values(array_filter($this->activeUsers($em), static fn (User $u) => in_array(User::ROLE_ADMIN, $u->getRoles(), true)));
    }

    /** @return list<User> rolünde açıkça ROLE_DEPO olanlar; hiç yoksa yöneticiler */
    private function stockKeepers(EntityManagerInterface $em): array
    {
        $keepers = array_values(array_filter(
            $this->activeUsers($em),
            static fn (User $u) => in_array(User::ROLE_DEPO, $u->getRoles(), true) && !in_array(User::ROLE_ADMIN, $u->getRoles(), true),
        ));

        return [] !== $keepers ? $keepers : $this->admins($em);
    }

    /** @return list<User> */
    private function activeUsers(EntityManagerInterface $em): array
    {
        return $em->getRepository(User::class)->findBy(['active' => true]);
    }

    private static function managed(EntityManagerInterface $em, ?User $user): ?User
    {
        if (null === $user || null === $user->getId() || $em->contains($user)) {
            return $user;
        }

        return $em->getReference(User::class, $user->getId());
    }
}
