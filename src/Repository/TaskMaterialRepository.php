<?php

namespace App\Repository;

use App\Entity\SubTask;
use App\Entity\TaskMaterial;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TaskMaterial>
 */
class TaskMaterialRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TaskMaterial::class);
    }

    /** @return list<TaskMaterial> */
    public function findBySubTask(SubTask $subTask): array
    {
        return $this->findBy(['subTask' => $subTask], ['id' => 'ASC']);
    }

    /** @return list<TaskMaterial> Henüz stoktan düşülmemiş malzemeler. */
    public function findPendingBySubTask(SubTask $subTask): array
    {
        return $this->findBy(['subTask' => $subTask, 'usedQuantity' => null], ['id' => 'ASC']);
    }

    /**
     * Bekleyen malzemeler, satır kilidiyle ve taze okunarak (açık bir transaction içinde çağrılmalı).
     *
     * @return list<TaskMaterial>
     */
    public function findPendingBySubTaskForUpdate(SubTask $subTask): array
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.subTask = :s')->setParameter('s', $subTask)
            ->andWhere('m.usedQuantity IS NULL')
            ->orderBy('m.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /** @return list<TaskMaterial> Stoktan düşülmüş malzemeler. */
    public function findConsumedBySubTask(SubTask $subTask): array
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.subTask = :s')->setParameter('s', $subTask)
            ->andWhere('m.usedQuantity IS NOT NULL')
            ->orderBy('m.id', 'ASC')
            ->getQuery()->getResult();
    }
}
