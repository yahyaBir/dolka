<?php

namespace App\Doctrine;

use App\Entity\ActivityLog;
use App\Entity\Attachment;
use App\Entity\Comment;
use App\Entity\Project;
use App\Entity\StatusChange;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\TaskMaterial;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Util\Quantity;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Etkinlik geçmişini tek yerden üretir: her flush'ta eklenen/değişen/silinen proje, görev, alt görev, yorum,
 * dosya ve malzemelere bakar. Controller'lar bir şey çağırmaz; yeni yazma yolları da kendiliğinden kaydedilir.
 * Hangi alanların izlendiği ve Türkçe adları TRACKED'da; cümle kalıpları aşağıdaki metodlarda.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class ActivityRecorder
{
    /** Değişimi "güncellendi" sayılan alanlar ve görünen adları. Statü, sıra, sürüm gibi alanlar bilerek yok. */
    private const TRACKED = [
        Project::class => [
            'name' => 'Ad', 'customer' => 'Müşteri', 'machineType' => 'Makine tipi', 'manager' => 'Proje sorumlusu',
            'startDate' => 'Başlangıç', 'dueDate' => 'Termin', 'description' => 'Açıklama',
        ],
        Task::class => ['title' => 'Başlık', 'priority' => 'Öncelik', 'dueDate' => 'Termin', 'description' => 'Açıklama'],
        SubTask::class => [
            'title' => 'Başlık', 'department' => 'Departman', 'estimatedHours' => 'Tahmini süre',
            'dueDate' => 'Termin', 'description' => 'Açıklama',
        ],
    ];

    public function __construct(
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $logs = [];

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $logs[] = $this->created($entity);
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            array_push($logs, ...$this->updated($entity, $uow->getEntityChangeSet($entity)));
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $logs[] = $this->removed($entity);
        }

        $meta = $em->getClassMetadata(ActivityLog::class);
        foreach (array_filter($logs) as [$type, $project, $task, $subTask, $actor, $summary, $detail]) {
            $log = new ActivityLog($type, $project, $task, $subTask, $this->managed($em, $actor ?? $this->currentUser()), $summary, $detail, $this->clock->now());
            $em->persist($log);
            $uow->computeChangeSet($meta, $log);
        }
    }

    /** @return array{string, Project, ?Task, ?SubTask, ?User, string, ?string}|null */
    private function created(object $e): ?array
    {
        return match (true) {
            $e instanceof Project => [ActivityLog::PROJECT_CREATED, $e, null, null, $e->getCreatedBy(), sprintf('Proje oluşturuldu: %s %s', $e->getCode(), $e->getName()), null],
            $e instanceof Task => [ActivityLog::TASK_CREATED, $e->getProject(), $e, null, $e->getCreatedBy(), sprintf('Görev eklendi: %s', self::taskLabel($e)), null],
            $e instanceof SubTask => [ActivityLog::SUBTASK_CREATED, $e->getProject(), $e->getTask(), $e, null, sprintf('Alt görev eklendi: %s', $e->getTitle()), null],
            $e instanceof StatusChange => [
                ActivityLog::SUBTASK_STATUS, $e->getSubTask()->getProject(), $e->getSubTask()->getTask(), $e->getSubTask(), $e->getUser(),
                sprintf('%s: %s → %s', $e->getSubTask()->getTitle(), $e->getFromStatus()->label(), $e->getToStatus()->label()), $e->getNote(),
            ],
            $e instanceof Comment => [
                ActivityLog::COMMENT_ADDED, $e->getTask()->getProject(), $e->getTask(), $e->getSubTask(), $e->getAuthor(),
                sprintf('Yorum yazıldı: %s', $e->getSubTask()?->getTitle() ?? self::taskLabel($e->getTask())), $e->getBody(),
            ],
            $e instanceof Attachment => [
                ActivityLog::ATTACHMENT_ADDED, $e->getTask()->getProject(), $e->getTask(), $e->getSubTask(), $e->getUploadedBy(),
                sprintf('Dosya eklendi: %s', $e->getOriginalName()), null,
            ],
            $e instanceof TaskMaterial => [
                ActivityLog::MATERIAL_ADDED, $e->getTask()->getProject(), $e->getTask(), $e->getSubTask(), $e->getCreatedBy(),
                sprintf('Malzeme eklendi: %s', self::materialLabel($e)), null,
            ],
            default => null,
        };
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes
     *
     * @return list<array{string, Project, ?Task, ?SubTask, ?User, string, ?string}>
     */
    private function updated(object $e, array $changes): array
    {
        $logs = [];
        $fields = $this->changedLabels($e, $changes);

        if ($e instanceof Project) {
            // Özgün değer bazen ham metin olarak gelir (enum'a çevrilmemiş); ikisini de kabul et.
            $from = isset($changes['status']) ? ProjectStatus::from($changes['status'][0] instanceof ProjectStatus ? $changes['status'][0]->value : (string) $changes['status'][0]) : null;
            if (null !== $from && $from !== $e->getStatus()) {
                $logs[] = [ActivityLog::PROJECT_STATUS, $e, null, null, null, sprintf('Proje durumu: %s → %s', $from->label(), $e->getStatus()->label()), null];
            }
            if ([] !== $fields) {
                $logs[] = [ActivityLog::PROJECT_UPDATED, $e, null, null, null, sprintf('Proje güncellendi: %s %s (%s)', $e->getCode(), $e->getName(), implode(', ', $fields)), null];
            }
        } elseif ($e instanceof Task && [] !== $fields) {
            $logs[] = [ActivityLog::TASK_UPDATED, $e->getProject(), $e, null, null, sprintf('Görev güncellendi: %s (%s)', self::taskLabel($e), implode(', ', $fields)), null];
        } elseif ($e instanceof SubTask) {
            if (isset($changes['assignee']) && $changes['assignee'][0] !== $changes['assignee'][1]) {
                $logs[] = [ActivityLog::SUBTASK_ASSIGNED, $e->getProject(), $e->getTask(), $e, null, sprintf('Sorumlu: %s → %s', $e->getTitle(), $e->getAssignee()?->getFullName() ?? 'Atanmamış'), null];
            }
            if ([] !== $fields) {
                $logs[] = [ActivityLog::SUBTASK_UPDATED, $e->getProject(), $e->getTask(), $e, null, sprintf('Alt görev güncellendi: %s (%s)', $e->getTitle(), implode(', ', $fields)), null];
            }
        }

        return $logs;
    }

    /** @return array{string, Project, ?Task, ?SubTask, ?User, string, ?string}|null */
    private function removed(object $e): ?array
    {
        return match (true) {
            $e instanceof Attachment => [ActivityLog::ATTACHMENT_REMOVED, $e->getTask()->getProject(), $e->getTask(), $e->getSubTask(), null, sprintf('Dosya silindi: %s', $e->getOriginalName()), null],
            $e instanceof TaskMaterial => [ActivityLog::MATERIAL_REMOVED, $e->getTask()->getProject(), $e->getTask(), $e->getSubTask(), null, sprintf('Malzeme kaldırıldı: %s', self::materialLabel($e)), null],
            default => null,
        };
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changes
     *
     * @return list<string>
     */
    private function changedLabels(object $e, array $changes): array
    {
        $labels = [];
        foreach (self::TRACKED[$e::class] ?? [] as $field => $label) {
            if (isset($changes[$field]) && self::differs($changes[$field][0], $changes[$field][1])) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /** Formdan gelen aynı değer (yeni tarih nesnesi, "3.50" ↔ "3.5", null ↔ "") değişiklik sayılmaz. */
    private static function differs(mixed $old, mixed $new): bool
    {
        if ($old instanceof \DateTimeInterface && $new instanceof \DateTimeInterface) {
            return $old->format('Y-m-d H:i:s') !== $new->format('Y-m-d H:i:s');
        }
        if (is_object($old) || is_object($new)) {
            return $old !== $new;
        }
        if (is_numeric($old) && is_numeric($new)) {
            return (float) $old !== (float) $new;
        }

        return trim((string) $old) !== trim((string) $new);
    }

    private static function taskLabel(Task $task): string
    {
        return sprintf('#%d %s', $task->getNumber(), $task->getTitle());
    }

    private static function materialLabel(TaskMaterial $m): string
    {
        $item = $m->getItem();

        return sprintf('%s %s — %s %s', $item->getCode(), $item->getName(), Quantity::format($m->getPlannedQuantity()), $item->getUnit()->label());
    }

    private function currentUser(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    /** Oturumdaki kullanıcı bu EntityManager'da değilse (ör. clear sonrası) referansla bağlanır. */
    private function managed(EntityManagerInterface $em, ?User $user): ?User
    {
        if (null === $user || null === $user->getId() || $em->contains($user)) {
            return $user;
        }

        return $em->getReference(User::class, $user->getId());
    }
}
