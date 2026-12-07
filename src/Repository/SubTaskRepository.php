<?php

namespace App\Repository;

use App\Entity\Project;
use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\Department;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SubTask>
 */
class SubTaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SubTask::class);
    }

    private function withContext(): QueryBuilder
    {
        return $this->createQueryBuilder('s')
            ->join('s.task', 't')->addSelect('t')
            ->join('t.project', 'p')->addSelect('p');
    }

    /** Yalnızca devam eden (tamamlanmamış / iptal edilmemiş) projelerin işleri. */
    private function inOpenProjects(QueryBuilder $qb): QueryBuilder
    {
        return $qb->andWhere('p.status IN (:openProjects)')
            ->setParameter('openProjects', array_values(array_map(
                static fn (ProjectStatus $s) => $s->value,
                array_filter(ProjectStatus::cases(), static fn (ProjectStatus $s) => $s->isOpen()),
            )));
    }

    /**
     * Çalışanın açık (bitmemiş, iptal edilmemiş) alt görevleri; termini yakın olan önce.
     *
     * @return SubTask[]
     */
    public function findOpenForAssignee(User $user): array
    {
        return $this->inOpenProjects($this->withContext())
            ->andWhere('s.assignee = :user')
            ->andWhere('s.status NOT IN (:closed)')
            ->setParameter('user', $user)
            ->setParameter('closed', [WorkStatus::Done->value, WorkStatus::Cancelled->value])
            ->addSelect('CASE WHEN s.dueDate IS NULL THEN 1 ELSE 0 END AS HIDDEN noDue')
            ->orderBy('noDue', 'ASC')
            ->addOrderBy('s.dueDate', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Çalışanın son tamamladığı alt görevler.
     *
     * @return SubTask[]
     */
    public function findRecentlyDoneForAssignee(User $user, int $limit = 10): array
    {
        return $this->withContext()
            ->andWhere('s.assignee = :user')
            ->andWhere('s.status = :done')
            ->setParameter('user', $user)
            ->setParameter('done', WorkStatus::Done->value)
            ->orderBy('s.completedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    /**
     * Pano kartları: açık alt görevler + $doneSince'ten beri tamamlananlar (iptaller hariç).
     * $project verilirse yalnızca o proje (durumu ne olursa olsun); verilmezse devam eden tüm projeler.
     * Sıralama panoda yapılır (öncelik ağırlığı PHP'de).
     *
     * @return SubTask[]
     */
    public function findForBoard(
        \DateTimeImmutable $doneSince,
        ?Project $project = null,
        ?Department $department = null,
        ?User $assignee = null,
    ): array {
        $qb = $this->withContext()
            ->leftJoin('s.assignee', 'u')->addSelect('u')
            ->andWhere('s.status IN (:open) OR (s.status = :done AND s.completedAt >= :doneSince)')
            ->setParameter('open', array_values(array_map(
                static fn (WorkStatus $s) => $s->value,
                array_filter(WorkStatus::cases(), static fn (WorkStatus $s) => $s->isOpen()),
            )))
            ->setParameter('done', WorkStatus::Done->value)
            ->setParameter('doneSince', $doneSince, Types::DATETIME_IMMUTABLE);

        if (null !== $project) {
            $qb->andWhere('t.project = :project')->setParameter('project', $project);
        } else {
            $this->inOpenProjects($qb);
        }
        if (null !== $department) {
            $qb->andWhere('s.department = :department')->setParameter('department', $department->value);
        }
        if (null !== $assignee) {
            $qb->andWhere('s.assignee = :assignee')->setParameter('assignee', $assignee);
        }

        return $qb->orderBy('s.id', 'ASC')->getQuery()->getResult();
    }

    /** @return SubTask[] Yöneticinin onayını bekleyenler (en eski önce). */
    public function findInReview(): array
    {
        return $this->inOpenProjects($this->withContext())
            ->leftJoin('s.assignee', 'u')->addSelect('u')
            ->andWhere('s.status = :review')
            ->setParameter('review', WorkStatus::Review->value)
            ->orderBy('s.id', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return SubTask[] Termini geçmiş açık alt görevler. */
    public function findOverdue(\DateTimeImmutable $today): array
    {
        return $this->inOpenProjects($this->withContext())
            ->leftJoin('s.assignee', 'u')->addSelect('u')
            ->andWhere('s.dueDate < :today')
            ->andWhere('s.status NOT IN (:closed)')
            ->setParameter('today', $today, Types::DATE_IMMUTABLE)
            ->setParameter('closed', [WorkStatus::Done->value, WorkStatus::Cancelled->value])
            ->orderBy('s.dueDate', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Departman yükü: açık projelerdeki açık alt görevler, departmana ve statüye göre. Departman alt görevde yoksa
     * sorumlunun departmanı; o da yoksa "Departmansız" (anahtar ''). Toplama PHP'de: SQLite/PostgreSQL farkı olmasın.
     *
     * @return array<string, array{label: string, todo: int, in_progress: int, on_hold: int, review: int, total: int, overdue: int}>
     *               Department enum sırasında, boş departmanlar yok, "Departmansız" en sonda
     */
    public function departmentLoad(\DateTimeImmutable $today): array
    {
        $subTasks = $this->inOpenProjects($this->createQueryBuilder('s')->join('s.task', 't')->join('t.project', 'p'))
            ->leftJoin('s.assignee', 'u')->addSelect('u')
            ->andWhere('s.status NOT IN (:closed)')
            ->setParameter('closed', [WorkStatus::Done->value, WorkStatus::Cancelled->value])
            ->getQuery()->getResult();

        $rows = [];
        foreach ([...Department::cases(), null] as $department) {
            $rows[$department?->value ?? ''] = [
                'label' => $department?->label() ?? 'Departmansız',
                'todo' => 0, 'in_progress' => 0, 'on_hold' => 0, 'review' => 0, 'total' => 0, 'overdue' => 0,
            ];
        }
        /** @var SubTask $s */
        foreach ($subTasks as $s) {
            $key = ($s->getDepartment() ?? $s->getAssignee()?->getDepartment())?->value ?? '';
            ++$rows[$key][$s->getStatus()->value];
            ++$rows[$key]['total'];
            if ($s->isOverdue($today)) {
                ++$rows[$key]['overdue'];
            }
        }

        return array_filter($rows, static fn (array $r) => $r['total'] > 0);
    }
}
