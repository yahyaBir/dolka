<?php

namespace App\Repository;

use App\Entity\Project;
use App\Enum\ProjectStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Project>
 */
class ProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    public function maxSequenceForYear(int $year): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('MAX(p.codeSequence)')
            ->andWhere('p.codeYear = :year')
            ->setParameter('year', $year)
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * Proje listesi. $status: bir ProjectStatus değeri, 'open' (devam edenler, varsayılan) veya 'all'.
     *
     * @return Project[]
     */
    public function search(?string $q, string $status = 'open'): array
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.machineType', 'm')->addSelect('m')
            ->leftJoin('p.manager', 'u')->addSelect('u')
            ->addSelect('CASE WHEN p.dueDate IS NULL THEN 1 ELSE 0 END AS HIDDEN noDue')
            ->orderBy('noDue', 'ASC')
            ->addOrderBy('p.dueDate', 'ASC')
            ->addOrderBy('p.id', 'DESC');

        if ($q) {
            $qb->andWhere('LOWER(p.code) LIKE :q OR LOWER(p.name) LIKE :q OR LOWER(p.customer) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($q).'%');
        }

        if ('open' === $status) {
            $qb->andWhere('p.status IN (:open)')->setParameter('open', self::openStatusValues());
        } elseif ('all' !== $status && null !== $enum = ProjectStatus::tryFrom($status)) {
            $qb->andWhere('p.status = :status')->setParameter('status', $enum->value);
        }

        return $qb->getQuery()->getResult();
    }

    /** @return Project[] Termini geçmiş, kapanmamış projeler. */
    public function findOverdue(\DateTimeImmutable $today): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.dueDate < :today')
            ->andWhere('p.status IN (:open)')
            ->setParameter('today', $today, Types::DATE_IMMUTABLE)
            ->setParameter('open', self::openStatusValues())
            ->orderBy('p.dueDate', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return list<string> */
    private static function openStatusValues(): array
    {
        return array_values(array_map(
            static fn (ProjectStatus $s) => $s->value,
            array_filter(ProjectStatus::cases(), static fn (ProjectStatus $s) => $s->isOpen()),
        ));
    }
}
