<?php

namespace App\Repository;

use App\Entity\StockCount;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockCount>
 */
class StockCountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockCount::class);
    }

    /** @return StockCount[] Açık sayımlar önce, sonra en yeni. */
    public function findForList(int $limit = 50): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.category', 'cat')->addSelect('cat')
            ->addSelect("CASE WHEN c.status = 'open' THEN 0 ELSE 1 END AS HIDDEN openFirst")
            ->orderBy('openFirst', 'ASC')
            ->addOrderBy('c.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /** Satırları kartlarıyla birlikte (sayım ekranı). */
    public function findWithLines(int $id): ?StockCount
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.lines', 'l')->addSelect('l')
            ->leftJoin('l.item', 'i')->addSelect('i')
            ->andWhere('c.id = :id')->setParameter('id', $id)
            ->orderBy('i.location', 'ASC')
            ->addOrderBy('i.code', 'ASC')
            ->getQuery()->getOneOrNullResult();
    }
}
