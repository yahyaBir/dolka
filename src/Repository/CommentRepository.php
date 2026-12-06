<?php

namespace App\Repository;

use App\Entity\Comment;
use App\Entity\SubTask;
use App\Entity\Task;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Comment>
 */
class CommentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Comment::class);
    }

    /** @return list<Comment> Görevin kendi yorumları (alt görevlerinki hariç), eskiden yeniye. */
    public function findForTask(Task $task): array
    {
        return $this->createQueryBuilder('c')->leftJoin('c.author', 'a')->addSelect('a')
            ->andWhere('c.task = :t')->setParameter('t', $task)
            ->andWhere('c.subTask IS NULL')
            ->orderBy('c.createdAt', 'ASC')->addOrderBy('c.id', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return list<Comment> Alt görevin yorumları, eskiden yeniye. */
    public function findForSubTask(SubTask $subTask): array
    {
        return $this->createQueryBuilder('c')->leftJoin('c.author', 'a')->addSelect('a')
            ->andWhere('c.subTask = :s')->setParameter('s', $subTask)
            ->orderBy('c.createdAt', 'ASC')->addOrderBy('c.id', 'ASC')
            ->getQuery()->getResult();
    }
}
