<?php

namespace App\Repository;

use App\Entity\StatusChange;
use App\Entity\SubTask;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StatusChange>
 */
class StatusChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StatusChange::class);
    }

    /** @return StatusChange[] En yeni önce. */
    public function findForSubTask(SubTask $subTask): array
    {
        return $this->findBy(['subTask' => $subTask], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
