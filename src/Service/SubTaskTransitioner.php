<?php

namespace App\Service;

use App\Entity\StatusChange;
use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Exception\InsufficientStockException;
use App\Exception\TransitionNotAllowedException;
use App\Repository\TaskMaterialRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Alt görev statüsünü değiştirmenin TEK yolu.
 * Workflow kurallarını uygular, not zorunluluğunu kontrol eder, zaman damgalarını ve
 * statü geçmişini yazar, görev statüsünü ve proje durumunu günceller.
 */
final class SubTaskTransitioner
{
    /**
     * Arayüz için geçiş bilgileri. Sıra = butonların gösterilme sırası.
     * tone: primary (ana eylem) | neutral | danger
     */
    public const TRANSITIONS = [
        'start' => ['label' => 'Başla', 'tone' => 'primary', 'note' => false],
        'resume' => ['label' => 'Devam et', 'tone' => 'primary', 'note' => false],
        'submit' => ['label' => 'Kontrole gönder', 'tone' => 'primary', 'note' => false],
        'approve' => ['label' => 'Onayla', 'tone' => 'primary', 'note' => false],
        'hold' => ['label' => 'Beklet', 'tone' => 'neutral', 'note' => true],
        'reject' => ['label' => 'Geri gönder', 'tone' => 'neutral', 'note' => true],
        'reopen' => ['label' => 'Yeniden aç', 'tone' => 'neutral', 'note' => true],
        'restore' => ['label' => 'İptali geri al', 'tone' => 'neutral', 'note' => false],
        'cancel' => ['label' => 'İptal et', 'tone' => 'danger', 'note' => false],
    ];

    public function __construct(
        #[Target('subtask')]
        private readonly WorkflowInterface $workflow,
        private readonly EntityManagerInterface $em,
        private readonly TaskStatusCalculator $taskStatus,
        private readonly ClockInterface $clock,
        private readonly StockService $stock,
        private readonly TaskMaterialRepository $materials,
    ) {
    }

    /**
     * Kullanıcının bu alt görevde şu an yapabileceği geçişler (TRANSITIONS sırasıyla).
     *
     * @return array<string, array{label: string, tone: string, note: bool}>
     */
    public function availableTransitions(SubTask $subTask): array
    {
        if (!$subTask->getProject()->getStatus()->isOpen()) {
            return [];
        }

        $enabled = array_map(static fn ($t) => $t->getName(), $this->workflow->getEnabledTransitions($subTask));

        return array_filter(self::TRANSITIONS, static fn (string $name) => in_array($name, $enabled, true), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Panoda kartın bırakılabileceği sütunlar: hedef statü => geçiş adı.
     * İptal ve iptali geri alma panoda sürüklenerek yapılmaz (iptal sütunu yok).
     *
     * @return array<string, array{transition: string, screen: bool, label: string, tone: string, note: bool}>
     *               örn. ['in_progress' => ['transition' => 'start', 'label' => 'Başla', …]]
     */
    public function dropTargets(SubTask $subTask): array
    {
        if (!$subTask->getProject()->getStatus()->isOpen()) {
            return [];
        }

        $targets = [];
        $screen = null;
        foreach ($this->workflow->getEnabledTransitions($subTask) as $transition) {
            $name = $transition->getName();
            if (!isset(self::TRANSITIONS[$name]) || in_array($name, ['cancel', 'restore'], true)) {
                continue;
            }
            // screen: işlem bir ekranda tamamlanır (malzemeli onay); pano o ekrana gider.
            $isScreen = 'approve' === $name && ($screen ??= [] !== $this->materials->findPendingBySubTask($subTask));
            foreach ($transition->getTos() as $to) {
                $targets[$to] ??= ['transition' => $name, 'screen' => $isScreen] + self::TRANSITIONS[$name];
            }
        }

        return $targets;
    }

    public static function requiresNote(string $transition): bool
    {
        return self::TRANSITIONS[$transition]['note'] ?? false;
    }

    /**
     * @param array<int, string>|null $usedQuantities onayda malzeme id => kullanılan miktar (saklama biçimi); malzemesi olan alt görevde zorunlu
     * @param array<int, int|string>|null $expectedItems onay ekranında gösterilen malzeme id => kart id (kartı değişen satır reddedilir)
     *
     * @throws TransitionNotAllowedException
     * @throws InsufficientStockException malzemelerden biri için stok yetmiyorsa (hiçbir şey değişmez)
     */
    public function apply(SubTask $subTask, string $transition, User $user, ?string $note = null, ?array $usedQuantities = null, ?array $expectedItems = null): void
    {
        if (!isset(self::TRANSITIONS[$transition])) {
            throw new TransitionNotAllowedException('Bilinmeyen işlem.');
        }

        $note = null !== $note ? trim($note) : null;
        $note = '' === $note ? null : $note;

        $projectStatus = $subTask->getProject()->getStatus();
        if (!$projectStatus->isOpen()) {
            throw new TransitionNotAllowedException(sprintf(
                'Proje "%s" durumunda olduğu için işlem yapılamaz. Gerekirse yönetici projeyi yeniden açabilir.',
                $projectStatus->label(),
            ));
        }

        if (!$this->workflow->can($subTask, $transition)) {
            throw new TransitionNotAllowedException(sprintf(
                '"%s" işlemi şu anda yapılamaz (alt görev: %s).',
                self::TRANSITIONS[$transition]['label'],
                $subTask->getStatus()->label(),
            ));
        }

        if (self::requiresNote($transition) && null === $note) {
            throw new TransitionNotAllowedException(sprintf('"%s" için bir açıklama yazın.', self::TRANSITIONS[$transition]['label']));
        }
        if (null !== $note && mb_strlen($note) > 255) {
            throw new TransitionNotAllowedException('Açıklama en fazla 255 karakter olabilir.');
        }

        // Malzemeli onay yalnızca onay ekranından (kullanılan miktarlarla) yapılır.
        $consumes = 'approve' === $transition && (null !== $usedQuantities || [] !== $this->materials->findPendingBySubTask($subTask));
        if ($consumes && null === $usedQuantities) {
            throw new TransitionNotAllowedException('Bu alt görevin malzemeleri var; onay ekranından kullanılan miktarları girerek onaylayın.');
        }

        // Statü ve stok birlikte değişir ya da hiçbiri değişmez.
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            if ($consumes) {
                $this->stock->consumeMaterials($subTask, $usedQuantities, $user, $expectedItems);
            }
            if ('reopen' === $transition) {
                // Yeniden açılan işin düşülmüş malzemeleri stoğa döner ve tekrar düzenlenebilir olur.
                $this->stock->returnMaterials($subTask, $user);
            }
            $this->transition($subTask, $transition, $user, $note);
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw match (true) {
                $e instanceof OptimisticLockException => new TransitionNotAllowedException('Bu alt görev siz işlem yaparken başka biri tarafından değiştirildi. Sayfayı yenileyip tekrar deneyin.', previous: $e),
                $e instanceof InsufficientStockException, $e instanceof TransitionNotAllowedException => $e,
                $e instanceof \InvalidArgumentException => new TransitionNotAllowedException($e->getMessage(), previous: $e),
                default => $e,
            };
        }
    }

    /** Malzemeli onayda onay ekranı gerekir (genel işlem adresi reddeder). */
    public function requiresApprovalScreen(SubTask $subTask): bool
    {
        return $this->workflow->can($subTask, 'approve') && [] !== $this->materials->findPendingBySubTask($subTask);
    }

    private function transition(SubTask $subTask, string $transition, User $user, ?string $note): void
    {
        $from = $subTask->getStatus();
        $this->workflow->apply($subTask, $transition);
        $to = $subTask->getStatus();
        $now = $this->clock->now();

        if (WorkStatus::InProgress === $to) {
            $subTask->markStarted($now);
        }
        $subTask->markCompleted(WorkStatus::Done === $to ? $now : null);
        $subTask->setStatusNote(in_array($to, [WorkStatus::OnHold, WorkStatus::InProgress], true) && self::requiresNote($transition) ? $note : null);

        $this->em->persist(new StatusChange($subTask, $from, $to, $transition, $user, $note, $now));

        $this->taskStatus->refresh($subTask->getTask());

        // İlk iş başladığında planlamadaki proje otomatik "Üretimde" olur.
        $project = $subTask->getProject();
        if (WorkStatus::InProgress === $to && ProjectStatus::Planning === $project->getStatus()) {
            $project->setStatus(ProjectStatus::InProduction);
        }

        $this->em->flush();
    }
}
