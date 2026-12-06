<?php

namespace App\Tests\Functional;

use App\Entity\StatusChange;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Exception\TransitionNotAllowedException;
use App\Service\SubTaskTransitioner;
use App\Tests\Support\DatabaseTestCase;

/** Statü geçişleri: gerçek workflow, yetkiler (guard) ve veritabanı ile. */
final class SubTaskTransitionerTest extends DatabaseTestCase
{
    private SubTaskTransitioner $transitioner;
    private User $admin;
    private User $worker;
    private User $otherWorker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transitioner = static::getContainer()->get(SubTaskTransitioner::class);
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->otherWorker = $this->makeUser('kalfa');
    }

    private function workerSubTask(WorkStatus $status = WorkStatus::Todo)
    {
        return $this->makeSubTask($this->makeTask($this->makeProject($this->admin)), $this->worker, status: $status);
    }

    public function testWorkerCompletesHappyPath(): void
    {
        $sub = $this->workerSubTask();
        $this->actAs($this->worker);

        $this->transitioner->apply($sub, 'start', $this->worker);
        self::assertSame(WorkStatus::InProgress, $sub->getStatus());
        self::assertNotNull($sub->getStartedAt());
        self::assertSame(WorkStatus::InProgress, $sub->getTask()->getStatus(), 'Görev statüsü güncellenir');
        self::assertSame(ProjectStatus::InProduction, $sub->getProject()->getStatus(), 'İlk işte proje Üretimde olur');

        $this->transitioner->apply($sub, 'submit', $this->worker);
        self::assertSame(WorkStatus::Review, $sub->getStatus());
        self::assertNull($sub->getCompletedAt());

        $this->actAs($this->admin);
        $this->transitioner->apply($sub, 'approve', $this->admin);
        self::assertSame(WorkStatus::Done, $sub->getStatus());
        self::assertNotNull($sub->getCompletedAt());
        self::assertSame(WorkStatus::Done, $sub->getTask()->getStatus());

        $sub = $this->reload($sub);
        self::assertSame(WorkStatus::Done, $sub->getStatus(), 'Veritabanına yazıldı');
        $history = $this->em->getRepository(StatusChange::class)->findForSubTask($sub);
        self::assertSame(['approve', 'submit', 'start'], array_map(static fn (StatusChange $c) => $c->getTransition(), $history));
        self::assertSame('patron', $history[0]->getUser()->getUsername());
    }

    public function testWorkerCannotTouchSomeoneElsesSubTask(): void
    {
        $sub = $this->workerSubTask();
        $this->actAs($this->otherWorker);

        self::assertSame([], $this->transitioner->availableTransitions($sub));
        $this->expectException(TransitionNotAllowedException::class);
        $this->transitioner->apply($sub, 'start', $this->otherWorker);
    }

    public function testWorkerCannotApproveOwnWork(): void
    {
        $sub = $this->workerSubTask(WorkStatus::Review);
        $this->actAs($this->worker);

        self::assertArrayNotHasKey('approve', $this->transitioner->availableTransitions($sub));
        $this->expectException(TransitionNotAllowedException::class);
        $this->transitioner->apply($sub, 'approve', $this->worker);
    }

    public function testAvailableTransitionsPerRole(): void
    {
        $sub = $this->workerSubTask(WorkStatus::InProgress);

        $this->actAs($this->worker);
        self::assertSame(['submit', 'hold'], array_keys($this->transitioner->availableTransitions($sub)));

        $this->actAs($this->admin);
        self::assertSame(['submit', 'hold', 'cancel'], array_keys($this->transitioner->availableTransitions($sub)));
    }

    public function testCannotSkipSteps(): void
    {
        $sub = $this->workerSubTask();
        $this->actAs($this->admin);

        $this->expectException(TransitionNotAllowedException::class);
        $this->expectExceptionMessage('şu anda yapılamaz');
        $this->transitioner->apply($sub, 'approve', $this->admin);
    }

    public function testHoldRequiresNoteAndStoresIt(): void
    {
        $sub = $this->workerSubTask(WorkStatus::InProgress);
        $this->actAs($this->worker);

        try {
            $this->transitioner->apply($sub, 'hold', $this->worker, '   ');
            self::fail('Not olmadan bekletilmemeli');
        } catch (TransitionNotAllowedException $e) {
            self::assertStringContainsString('açıklama yazın', $e->getMessage());
            self::assertSame(WorkStatus::InProgress, $sub->getStatus(), 'Statü değişmemeli');
        }

        $this->transitioner->apply($sub, 'hold', $this->worker, 'Rulman bekleniyor');
        self::assertSame(WorkStatus::OnHold, $sub->getStatus());
        self::assertSame('Rulman bekleniyor', $sub->getStatusNote());
        self::assertSame(WorkStatus::OnHold, $sub->getTask()->getStatus());

        $this->transitioner->apply($sub, 'resume', $this->worker);
        self::assertNull($sub->getStatusNote(), 'Devam edince bekleme notu temizlenir');
    }

    public function testRejectSendsBackWithReason(): void
    {
        $sub = $this->workerSubTask(WorkStatus::Review);
        $this->actAs($this->admin);

        $this->transitioner->apply($sub, 'reject', $this->admin, 'Kaynak dikişleri temizlenmeli');
        self::assertSame(WorkStatus::InProgress, $sub->getStatus());
        self::assertSame('Kaynak dikişleri temizlenmeli', $sub->getStatusNote());
    }

    public function testReopenClearsCompletionButKeepsFirstStart(): void
    {
        $sub = $this->workerSubTask();
        $this->actAs($this->admin);
        foreach (['start', 'submit', 'approve'] as $t) {
            $this->transitioner->apply($sub, $t, $this->admin);
        }
        $startedAt = $sub->getStartedAt();

        $this->transitioner->apply($sub, 'reopen', $this->admin, 'Müşteri değişiklik istedi');
        self::assertSame(WorkStatus::InProgress, $sub->getStatus());
        self::assertNull($sub->getCompletedAt());
        self::assertEquals($startedAt, $sub->getStartedAt());
        self::assertSame(WorkStatus::InProgress, $sub->getTask()->getStatus());
    }

    public function testCancelAndRestore(): void
    {
        $task = $this->makeTask($this->makeProject($this->admin));
        $keep = $this->makeSubTask($task, $this->worker, 'Bitti', WorkStatus::Done);
        $drop = $this->makeSubTask($task, $this->worker, 'Gereksiz', WorkStatus::Todo);
        self::assertSame(WorkStatus::InProgress, $task->getStatus());

        $this->actAs($this->admin);
        $this->transitioner->apply($drop, 'cancel', $this->admin);
        self::assertSame(WorkStatus::Done, $task->getStatus(), 'İptal edilen alt görev hesaba katılmaz');

        $this->transitioner->apply($drop, 'restore', $this->admin);
        self::assertSame(WorkStatus::Todo, $drop->getStatus());
        self::assertSame(WorkStatus::InProgress, $task->getStatus());
        self::assertSame(WorkStatus::Done, $keep->getStatus());
    }

    public function testProjectNotChangedIfAlreadyOnHold(): void
    {
        $project = $this->makeProject($this->admin, status: ProjectStatus::OnHold);
        $sub = $this->makeSubTask($this->makeTask($project), $this->worker);
        $this->actAs($this->worker);

        $this->transitioner->apply($sub, 'start', $this->worker);
        self::assertSame(ProjectStatus::OnHold, $project->getStatus(), 'Yalnızca Planlama → Üretimde otomatik');
    }

    public function testClosedProjectBlocksTransitions(): void
    {
        $project = $this->makeProject($this->admin);
        $sub = $this->makeSubTask($this->makeTask($project), $this->worker);
        $project->setStatus(ProjectStatus::Cancelled);
        $this->em->flush();

        $this->actAs($this->admin);
        self::assertSame([], $this->transitioner->availableTransitions($sub), 'Düğme gösterilmez');

        $this->expectException(TransitionNotAllowedException::class);
        $this->expectExceptionMessage('İptal');
        $this->transitioner->apply($sub, 'start', $this->admin);
    }

    public function testConcurrentChangeIsRejected(): void
    {
        $sub = $this->workerSubTask(WorkStatus::InProgress);
        // Başka bir istek bu arada alt görevi değiştirdi (sürüm arttı).
        $this->em->getConnection()->executeStatement('UPDATE sub_task SET version = version + 1 WHERE id = ?', [$sub->getId()]);

        $this->actAs($this->worker);
        $this->expectException(TransitionNotAllowedException::class);
        $this->expectExceptionMessage('başka biri tarafından değiştirildi');
        $this->transitioner->apply($sub, 'submit', $this->worker);
    }

    public function testHistoryUsesSameTimestampAsSubTask(): void
    {
        $sub = $this->workerSubTask(WorkStatus::Review);
        $this->actAs($this->admin);
        $this->transitioner->apply($sub, 'approve', $this->admin);

        $history = $this->em->getRepository(StatusChange::class)->findForSubTask($sub);
        self::assertEquals($sub->getCompletedAt(), $history[0]->getCreatedAt());
    }

    /** @return iterable<string, array{string, WorkStatus}> */
    public static function adminOnlyTransitions(): iterable
    {
        yield 'cancel' => ['cancel', WorkStatus::InProgress];
        yield 'restore' => ['restore', WorkStatus::Cancelled];
        yield 'reopen' => ['reopen', WorkStatus::Done];
        yield 'reject' => ['reject', WorkStatus::Review];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('adminOnlyTransitions')]
    public function testWorkerCannotUseAdminTransitions(string $transition, WorkStatus $from): void
    {
        $sub = $this->workerSubTask($from);
        $this->actAs($this->worker);

        try {
            $this->transitioner->apply($sub, $transition, $this->worker, 'sebep');
            self::fail('Çalışan yönetici işlemini yapabildi: '.$transition);
        } catch (TransitionNotAllowedException) {
            self::assertSame($from, $sub->getStatus());
        }
    }

    public function testUnknownTransition(): void
    {
        $this->actAs($this->admin);
        $this->expectException(TransitionNotAllowedException::class);
        $this->transitioner->apply($this->workerSubTask(), 'teleport', $this->admin);
    }

    public function testProjectCodesIncrementWithinYear(): void
    {
        $a = $this->makeProject($this->admin);
        $b = $this->makeProject($this->admin);
        self::assertSame($a->getCodeSequence() + 1, $b->getCodeSequence());
        self::assertMatchesRegularExpression('/^PRJ-\d{4}-\d{3}$/', $b->getCode());
    }
}
