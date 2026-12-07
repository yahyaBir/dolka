<?php

namespace App\Repository;

use App\Entity\ActivityLog;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ActivityLog>
 */
class ActivityLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActivityLog::class);
    }

    /** @return ActivityLog[] En yeni önce. */
    public function findForProject(Project $project, int $limit = 20): array
    {
        return $this->base()->andWhere('a.project = :p')->setParameter('p', $project)
            ->setMaxResults($limit)->getQuery()->getResult();
    }

    /** @return ActivityLog[] Görevin ve alt görevlerinin etkinlikleri, en yeni önce. */
    public function findForTask(Task $task, int $limit = 20): array
    {
        return $this->base()->andWhere('a.task = :t')->setParameter('t', $task)
            ->setMaxResults($limit)->getQuery()->getResult();
    }

    /** @return ActivityLog[] */
    public function findRecent(int $limit = 10): array
    {
        return $this->base()->setMaxResults($limit)->getQuery()->getResult();
    }

    /**
     * Yönetici etkinlik sayfası: süzgeçli, sayfalı. Bir fazlasını getirir; "sonraki sayfa var mı" buradan anlaşılır.
     *
     * @return ActivityLog[]
     */
    public function search(?Project $project, ?User $actor, int $page, int $perPage): array
    {
        $qb = $this->base();
        if (null !== $project) {
            $qb->andWhere('a.project = :p')->setParameter('p', $project);
        }
        if (null !== $actor) {
            $qb->andWhere('a.actor = :u')->setParameter('u', $actor);
        }

        return $qb->setFirstResult(max(0, $page - 1) * $perPage)->setMaxResults($perPage + 1)->getQuery()->getResult();
    }

    private function base(): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->addSelect('u', 'p', 't', 's')
            ->leftJoin('a.actor', 'u')
            ->join('a.project', 'p')
            ->leftJoin('a.task', 't')
            ->leftJoin('a.subTask', 's')
            ->orderBy('a.createdAt', 'DESC')
            ->addOrderBy('a.id', 'DESC');
    }
}
