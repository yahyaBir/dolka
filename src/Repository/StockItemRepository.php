<?php

namespace App\Repository;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\StockItem;
use App\Util\Quantity;
use App\Util\TurkishText;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<StockItem>
 */
class StockItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StockItem::class);
    }

    /**
     * Stok kartı listesi. Teknik özellik filtreleri (JSON) veritabanından bağımsız olsun diye
     * sonuç üzerinde PHP'de uygulanır (StockItemFilter).
     *
     * @param 'active'|'inactive'|'all' $status
     *
     * @return StockItem[]
     */
    public function search(
        ?string $q = null,
        ?Category $category = null,
        ?Brand $brand = null,
        bool $criticalOnly = false,
        string $status = 'active',
    ): array {
        $qb = $this->withContext();

        if (null !== $category) {
            $qb->andWhere('i.category = :category')->setParameter('category', $category);
        }
        if (null !== $brand) {
            $qb->andWhere('i.brand = :brand')->setParameter('brand', $brand);
        }
        if ($criticalOnly) {
            $qb->andWhere('i.criticalLevel IS NOT NULL AND i.quantity <= i.criticalLevel');
        }
        if ('all' !== $status) {
            $qb->andWhere('i.active = :active')->setParameter('active', 'active' === $status);
        }

        $items = $qb->orderBy('i.code', 'ASC')->getQuery()->getResult();

        // Metin araması PHP'de: SQL LOWER() "IŞIK"/"ışık" eşleşmesini her veritabanında doğru yapmıyor.
        if (null !== $q && '' !== trim($q)) {
            $items = array_values(array_filter($items, static fn (StockItem $i) => TurkishText::matches(
                $q, $i->getCode(), $i->getName(), $i->getPartNumber(), $i->getBrand()?->getName(),
            )));
        }

        return $items;
    }

    /** @return StockItem[] Aktif kartlardan kritik seviyede veya altında olanlar, en eksik önce. */
    public function findCritical(int $limit = 20): array
    {
        $items = $this->search(criticalOnly: true);
        usort($items, static fn (StockItem $a, StockItem $b) => bccomp(
            bcsub($a->getQuantity(), (string) $a->getCriticalLevel(), Quantity::SCALE),
            bcsub($b->getQuantity(), (string) $b->getCriticalLevel(), Quantity::SCALE),
            Quantity::SCALE,
        ));

        return array_slice($items, 0, $limit);
    }

    public function countCritical(): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->andWhere('i.active = true')
            ->andWhere('i.criticalLevel IS NOT NULL AND i.quantity <= i.criticalLevel')
            ->getQuery()->getSingleScalarResult();
    }

    private function withContext(): QueryBuilder
    {
        return $this->createQueryBuilder('i')
            ->join('i.category', 'c')->addSelect('c')
            ->leftJoin('i.brand', 'b')->addSelect('b')
            ->leftJoin('i.supplier', 's')->addSelect('s');
    }
}
