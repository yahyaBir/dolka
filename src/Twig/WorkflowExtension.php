<?php

namespace App\Twig;

use App\Entity\SubTask;
use App\Service\SubTaskTransitioner;
use Twig\Attribute\AsTwigFunction;

final class WorkflowExtension
{
    public function __construct(private readonly SubTaskTransitioner $transitioner)
    {
    }

    /**
     * Giriş yapan kullanıcının bu alt görevde yapabileceği işlemler.
     *
     * @return array<string, array{label: string, tone: string, note: bool}>
     */
    #[AsTwigFunction('subtask_transitions')]
    public function subtaskTransitions(SubTask $subTask): array
    {
        return $this->transitioner->availableTransitions($subTask);
    }

    /**
     * Panoda kartın sürüklenebileceği sütunlar (hedef statü => geçiş).
     *
     * @return array<string, array{transition: string, screen: bool, label: string, tone: string, note: bool}>
     */
    /** Onay, malzemeler için kullanılan miktarların girildiği ekrandan mı yapılmalı. */
    #[AsTwigFunction('subtask_needs_approval_screen')]
    public function subtaskNeedsApprovalScreen(SubTask $subTask): bool
    {
        return $this->transitioner->requiresApprovalScreen($subTask);
    }

    #[AsTwigFunction('subtask_drop_targets')]
    public function subtaskDropTargets(SubTask $subTask): array
    {
        return $this->transitioner->dropTargets($subTask);
    }
}
