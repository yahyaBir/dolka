<?php

namespace App\Repository;

use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Category>
 */
class CategoryRepository extends ServiceEntityRepository
{
    use NamedListTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Kategori listesi için kart sayılarıyla: [[0 => Category, 'itemCount' => int], …].
     *
     * @return list<array{0: Category, itemCount: int}>
     */
    public function findAllWithItemCounts(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin(\App\Entity\StockItem::class, 'i', 'WITH', 'i.category = c AND i.active = true')
            ->addSelect('COUNT(i.id) AS itemCount')
            ->groupBy('c.id')
            ->orderBy('c.active', 'DESC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery()->getResult();
    }
}
