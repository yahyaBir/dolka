<?php

namespace App\Repository;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function countUnread(User $user): int
    {
        return $this->count(['recipient' => $user, 'readAt' => null]);
    }

    /** @return list<Notification> En yeni önce; yorum, görev ve kişiler birlikte yüklenir. */
    public function findForUser(User $user, int $limit = 50): array
    {
        return $this->createQueryBuilder('n')
            ->join('n.comment', 'c')->addSelect('c')
            ->join('c.task', 't')->addSelect('t')
            ->leftJoin('c.subTask', 's')->addSelect('s')
            ->leftJoin('n.actor', 'a')->addSelect('a')
            ->andWhere('n.recipient = :u')->setParameter('u', $user)
            ->orderBy('n.createdAt', 'DESC')->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function markAllRead(User $user, \DateTimeImmutable $at): int
    {
        return $this->createQueryBuilder('n')->update()
            ->set('n.readAt', ':at')->setParameter('at', $at)
            ->andWhere('n.recipient = :u')->setParameter('u', $user)
            ->andWhere('n.readAt IS NULL')
            ->getQuery()->execute();
    }
}
