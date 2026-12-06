<?php

namespace App\Repository;

use App\Entity\StockItem;
use App\Entity\StockMovement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockMovement>
 */
class StockMovementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockMovement::class);
    }

    public function countForItem(StockItem $item): int
    {
        return $this->count(['item' => $item]);
    }

    /** @return StockMovement[] Kartın hareketleri, en yeni önce. */
    public function findForItem(StockItem $item, int $limit = 50): array
    {
        return $this->createQueryBuilder('m')
            ->leftJoin('m.user', 'u')->addSelect('u')
            ->andWhere('m.item = :item')
            ->setParameter('item', $item)
            ->orderBy('m.createdAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }
}
