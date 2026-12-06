<?php

namespace App\Tests\Functional\Planning;

use App\Entity\Project;
use App\Entity\Task;
use App\Entity\User;
use App\Enum\Priority;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Görev ekleme / düzenleme ve görev sayfası. */
final class TaskManagementTest extends DatabaseTestCase
{
    private User $admin;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->project = $this->makeProject($this->admin);
        $this->client->loginUser($this->admin);
    }

    private function createTask(string $title, array $extra = []): Task
    {
        $this->client->request('GET', '/projeler/'.$this->project->getCode().'/gorevler/yeni');
        $this->client->submitForm('Görevi ekle', ['task[title]' => $title] + $extra);

        return $this->em->getRepository(Task::class)->findOneBy(['title' => $title]);
    }

    public function testCreateTasksAreNumberedPerProject(): void
    {
        $other = $this->makeProject($this->admin, 'Diğer');
        $first = $this->createTask('Şasi imalatı', ['task[priority]' => Priority::Urgent->value, 'task[dueDate]' => '2026-02-01']);
        self::assertResponseRedirects('/gorevler/'.$first->getId());
        self::assertSame(1, $first->getNumber());
        self::assertSame(Priority::Urgent, $first->getPriority());
        self::assertSame($this->admin->getId(), $first->getCreatedBy()->getId());

        $second = $this->createTask('Elektrik panosu');
        self::assertSame(2, $second->getNumber());

        // Başka projenin numaraları 1'den başlar
        $this->client->request('GET', '/projeler/'.$other->getCode().'/gorevler/yeni');
        $this->client->submitForm('Görevi ekle', ['task[title]' => 'Diğer görev']);
        self::assertSame(1, $this->em->getRepository(Task::class)->findOneBy(['title' => 'Diğer görev'])->getNumber());

        $this->client->request('GET', '/projeler/'.$this->project->getCode());
        self::assertSelectorTextContains('[data-task="1"] h3', '#1 Şasi imalatı');
        self::assertSelectorTextContains('[data-task="1"]', 'Acil öncelik');
        self::assertSelectorTextContains('[data-task="2"] h3', '#2 Elektrik panosu');
        self::assertSelectorTextNotContains('[data-task="2"]', 'öncelik');
    }

    public function testFlashAfterCreate(): void
    {
        $this->createTask('Şasi imalatı');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '#1 Şasi imalatı eklendi');
        self::assertSelectorTextContains('main nav', $this->project->getCode());
        self::assertSelectorTextContains('main', 'Henüz alt görev yok');
    }

    public function testEmptyTitleIsRejectedAndNumberNotConsumed(): void
    {
        $this->client->request('GET', '/projeler/'.$this->project->getCode().'/gorevler/yeni');
        $this->client->submitForm('Görevi ekle');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Görev başlığı boş olamaz');

        self::assertSame(1, $this->createTask('Gerçek görev')->getNumber());
    }

    public function testEditTask(): void
    {
        $task = $this->makeTask($this->project, 'Eski başlık');
        $this->client->request('GET', '/gorevler/'.$task->getId().'/duzenle');
        self::assertSelectorNotExists('[name="task[status]"]', 'Görev statüsü elle değişmez');
        $this->client->submitForm('Değişiklikleri kaydet', [
            'task[title]' => 'Yeni başlık',
            'task[priority]' => Priority::High->value,
        ]);
        self::assertResponseRedirects('/gorevler/'.$task->getId());

        $task = $this->reload($task);
        self::assertSame('Yeni başlık', $task->getTitle());
        self::assertSame(Priority::High, $task->getPriority());
        self::assertSame(1, $task->getNumber());
    }

    public function testShowListsSubtasksWithComputedStatus(): void
    {
        $worker = $this->makeUser('usta');
        $task = $this->makeTask($this->project);
        $this->makeSubTask($task, $worker, 'Kesim', WorkStatus::Done);
        $this->makeSubTask($task, null, 'Kaynak');

        $this->client->request('GET', '/gorevler/'.$task->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', '#1 Şasi imalatı');
        self::assertSelectorTextContains('main section', 'Devam ediyor');
        self::assertSelectorTextContains('main section', '1/2 tamamlandı');
        self::assertSelectorCount(2, '[id^="alt-gorev-"]');
        self::assertAnySelectorTextContains('[id^="alt-gorev-"]', 'Usta Test');
        self::assertAnySelectorTextContains('[id^="alt-gorev-"]', 'Atanmadı');
        self::assertSelectorTextContains('main', 'Alt görev ekle');
    }
}
