<?php

namespace App\Repository;

use App\Entity\MachineType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MachineType>
 */
class MachineTypeRepository extends ServiceEntityRepository
{
    use NamedListTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MachineType::class);
    }
}
