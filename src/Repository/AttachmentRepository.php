<?php

namespace App\Repository;

use App\Entity\Attachment;
use App\Entity\SubTask;
use App\Entity\Task;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Attachment>
 */
class AttachmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Attachment::class);
    }

    /** @return list<Attachment> Görevin kendi dosyaları (alt görevlerinki hariç), en yeni önce. */
    public function findForTask(Task $task): array
    {
        return $this->createQueryBuilder('a')->leftJoin('a.uploadedBy', 'u')->addSelect('u')
            ->andWhere('a.task = :t')->setParameter('t', $task)
            ->andWhere('a.subTask IS NULL')
            ->orderBy('a.createdAt', 'DESC')->addOrderBy('a.id', 'DESC')
            ->getQuery()->getResult();
    }

    /** @return list<Attachment> Alt görevin dosyaları, en yeni önce. */
    public function findForSubTask(SubTask $subTask): array
    {
        return $this->createQueryBuilder('a')->leftJoin('a.uploadedBy', 'u')->addSelect('u')
            ->andWhere('a.subTask = :s')->setParameter('s', $subTask)
            ->orderBy('a.createdAt', 'DESC')->addOrderBy('a.id', 'DESC')
            ->getQuery()->getResult();
    }
}
