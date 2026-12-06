<?php

namespace App\Repository;

use App\Entity\Project;
use App\Entity\SubTask;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Util\TurkishText;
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

    /**
     * Proje listesi. $status: bir ProjectStatus değeri, 'open' (devam edenler, varsayılan) veya 'all'.
     *
     * @return Project[]
     */
    /**
     * Projelerin ilerleme yüzdeleri tek sorguda (Project::getProgress ile aynı kural:
     * iptal edilenler sayılmaz, alt görev yoksa %0). Liste sayfasında satır başına sorguyu önler.
     *
     * @param Project[] $projects
     *
     * @return array<int, int> proje id => yüzde
     */
    public function progressFor(array $projects): array
    {
        $ids = array_map(static fn (Project $p) => $p->getId(), $projects);
        if ([] === $ids) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(t.project) AS projectId')
            ->addSelect('COUNT(s.id) AS total')
            ->addSelect('SUM(CASE WHEN s.status = :done THEN 1 ELSE 0 END) AS done')
            ->from(SubTask::class, 's')
            ->join('s.task', 't')
            ->andWhere('t.project IN (:ids)')
            ->andWhere('s.status <> :cancelled')
            ->groupBy('t.project')
            ->setParameter('ids', $ids)
            ->setParameter('done', WorkStatus::Done->value)
            ->setParameter('cancelled', WorkStatus::Cancelled->value)
            ->getQuery()->getArrayResult();

        $progress = array_fill_keys($ids, 0);
        foreach ($rows as $row) {
            $progress[(int) $row['projectId']] = (int) floor((int) $row['done'] * 100 / (int) $row['total']);
        }

        return $progress;
    }

    /** Proje sayfası için: görevler, alt görevler ve sorumlular tek sorguda. */
    public function findOneWithTree(string $code): ?Project
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.machineType', 'm')->addSelect('m')
            ->leftJoin('p.manager', 'mg')->addSelect('mg')
            ->leftJoin('p.tasks', 't')->addSelect('t')
            ->leftJoin('t.subTasks', 's')->addSelect('s')
            ->leftJoin('s.assignee', 'a')->addSelect('a')
            ->andWhere('p.code = :code')
            ->setParameter('code', $code)
            ->orderBy('t.number', 'ASC')
            ->addOrderBy('s.position', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()->getOneOrNullResult();
    }

    public function search(?string $q, string $status = 'open'): array
    {
        $qb = $this->createQueryBuilder('p')
            ->leftJoin('p.machineType', 'm')->addSelect('m')
            ->leftJoin('p.manager', 'u')->addSelect('u')
            ->addSelect('CASE WHEN p.dueDate IS NULL THEN 1 ELSE 0 END AS HIDDEN noDue')
            ->orderBy('noDue', 'ASC')
            ->addOrderBy('p.dueDate', 'ASC')
            ->addOrderBy('p.id', 'DESC');

        if ('open' === $status) {
            $qb->andWhere('p.status IN (:open)')->setParameter('open', self::openStatusValues());
        } elseif ('all' !== $status && null !== $enum = ProjectStatus::tryFrom($status)) {
            $qb->andWhere('p.status = :status')->setParameter('status', $enum->value);
        }
        $projects = $qb->getQuery()->getResult();

        // Metin araması PHP'de: SQL LOWER() Türkçe I/ı/İ harflerini doğru çevirmiyor.
        if ($q) {
            $projects = array_values(array_filter($projects, static fn (Project $p) => TurkishText::matches($q, $p->getCode(), $p->getName(), $p->getCustomer())));
        }

        return $projects;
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
