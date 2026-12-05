<?php

namespace App\Repository;

use App\Entity\MachineType;
use App\Util\TurkishText;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MachineType>
 */
class MachineTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MachineType::class);
    }

    /**
     * UniqueEntity için: adı büyük/küçük harf ve boşluk farkı gözetmeden aynı olan tipler.
     * Liste küçük olduğundan karşılaştırma PHP'de, Türkçe kurallarla yapılır (veritabanından bağımsız).
     *
     * @param array{name: string} $criteria
     *
     * @return MachineType[]
     */
    public function findBySimilarName(array $criteria): array
    {
        $wanted = TurkishText::normalize($criteria['name']);

        return array_values(array_filter(
            $this->findAll(),
            static fn (MachineType $m) => TurkishText::normalize($m->getName()) === $wanted,
        ));
    }

    /** @return MachineType[] Aktifler önce, ada göre. */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['active' => 'DESC', 'name' => 'ASC']);
    }

    /** Formlarda seçim listesi: aktif tipler + (düzenlemede) projenin mevcut tipi pasif olsa bile. */
    public function createSelectableQueryBuilder(?MachineType $current = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('m')->andWhere('m.active = true')->orderBy('m.name', 'ASC');
        if (null !== $current?->getId()) {
            $qb->orWhere('m.id = :current')->setParameter('current', $current->getId());
        }

        return $qb;
    }
}
