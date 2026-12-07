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

    /** @return list<Notification> En yeni önce; bağlı yorum / alt görev / stok kartı ve kişiler birlikte yüklenir. */
    public function findForUser(User $user, int $limit = 50): array
    {
        return $this->createQueryBuilder('n')
            ->leftJoin('n.comment', 'c')->addSelect('c')
            ->leftJoin('c.task', 't')->addSelect('t')
            ->leftJoin('t.project', 'tp')->addSelect('tp')
            ->leftJoin('c.subTask', 's')->addSelect('s')
            ->leftJoin('n.subTask', 'ns')->addSelect('ns')
            ->leftJoin('ns.task', 'nt')->addSelect('nt')
            ->leftJoin('nt.project', 'np')->addSelect('np')
            ->leftJoin('n.stockItem', 'i')->addSelect('i')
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
