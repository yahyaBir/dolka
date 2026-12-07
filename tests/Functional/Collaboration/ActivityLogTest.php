<?php

namespace App\Tests\Functional\Collaboration;

use App\Entity\ActivityLog;
use App\Entity\Project;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;

/** Etkinlik geçmişi: kim, neyi, ne zaman değiştirdi — kayıt ve görünüm. */
final class ActivityLogTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private User $other;
    private Project $project;
    private Task $task;
    private SubTask $subTask;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->other = $this->makeUser('kalfa');
        $this->project = $this->makeProject($this->admin);
        $this->task = $this->makeTask($this->project, 'Şasi imalatı', $this->admin);
        $this->subTask = $this->makeSubTask($this->task, $this->worker, 'Kesim');
    }

    /** @return list<ActivityLog> en eskiden yeniye */
    private function logs(?string $type = null): array
    {
        $this->em->clear();
        $criteria = null === $type ? [] : ['type' => $type];

        return $this->em->getRepository(ActivityLog::class)->findBy($criteria, ['id' => 'ASC']);
    }

    public function testHelpersRecordCreations(): void
    {
        $types = array_map(static fn (ActivityLog $l) => $l->getType(), $this->logs());
        self::assertSame(['project.created', 'task.created', 'subtask.created'], $types);

        $task = $this->logs('task.created')[0];
        self::assertSame($this->admin->getId(), $task->getActor()?->getId(), 'görevi oluşturan yapan kişidir');
        self::assertSame($this->project->getId(), $task->getProject()->getId());
        self::assertSame($this->task->getId(), $task->getTask()?->getId());
        self::assertStringContainsString('Şasi imalatı', $task->getSummary());
    }

    public function testEditRecordsChangedFieldsOnlyWhenSomethingChanged(): void
    {
        $this->client->loginUser($this->admin);
        $url = '/gorevler/'.$this->task->getId().'/duzenle';

        $this->client->request('GET', $url);
        $this->client->submitForm('Değişiklikleri kaydet');
        self::assertCount(0, $this->logs('task.updated'), 'hiçbir şey değişmediyse kayıt yok');

        $this->client->request('GET', $url);
        $this->client->submitForm('Değişiklikleri kaydet', ['task[title]' => 'Şasi kaynağı', 'task[dueDate]' => '2027-03-01']);

        $logs = $this->logs('task.updated');
        self::assertCount(1, $logs);
        self::assertSame($this->admin->getId(), $logs[0]->getActor()?->getId());
        self::assertStringContainsString('Şasi kaynağı', $logs[0]->getSummary());
        self::assertStringContainsString('Başlık', $logs[0]->getSummary());
        self::assertStringContainsString('Termin', $logs[0]->getSummary());
    }

    public function testReassigningSubTaskIsItsOwnEvent(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/alt-gorevler/'.$this->subTask->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['sub_task[assignee]' => (string) $this->other->getId()]);

        $logs = $this->logs('subtask.assigned');
        self::assertCount(1, $logs);
        self::assertSame('Sorumlu: Kesim → '.$this->other->getFullName(), $logs[0]->getSummary());
        self::assertCount(0, $this->logs('subtask.updated'), 'yalnızca sorumlu değişti');
    }

    public function testStatusChangeIsAttributedToWhoeverPressedTheButton(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');
        $this->client->submitForm('Başla');
        self::assertResponseRedirects();

        $logs = $this->logs('subtask.status');
        self::assertCount(1, $logs);
        self::assertSame($this->worker->getId(), $logs[0]->getActor()?->getId());
        self::assertSame('Kesim: Yapılacak → Devam ediyor', $logs[0]->getSummary());
        self::assertSame($this->subTask->getId(), $logs[0]->getSubTask()?->getId());
        self::assertCount(0, $this->logs('subtask.updated'), 'statü değişimi ayrıca "güncellendi" sayılmaz');

        $project = $this->logs('project.status');
        self::assertCount(1, $project, 'ilk iş başlayınca proje Üretimde olur');
        self::assertSame('Proje durumu: Planlama → Üretimde', $project[0]->getSummary());
    }

    public function testCommentIsRecordedWithItsText(): void
    {
        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/gorevler/'.$this->task->getId());
        $this->client->submit($crawler->filter('#yorumlar form#yorum-yaz')->form(['body' => 'Sac geldi mi?']));

        $logs = $this->logs('comment.added');
        self::assertCount(1, $logs);
        self::assertSame($this->worker->getId(), $logs[0]->getActor()?->getId());
        self::assertSame('Sac geldi mi?', $logs[0]->getDetail());
    }

    public function testTaskPageShowsItsActivity(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/gorevler/'.$this->task->getId());

        self::assertSelectorExists('#etkinlik');
        self::assertSelectorTextContains('#etkinlik', 'Alt görev eklendi: Kesim');
    }

    public function testProjectPageShowsItsActivity(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/projeler/'.$this->project->getCode());

        self::assertSelectorTextContains('#etkinlik', 'Görev eklendi');
    }

    public function testActivityPageIsForAdminsAndFilters(): void
    {
        $otherProject = $this->makeProject($this->admin, 'Başka proje');

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/etkinlik');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/etkinlik');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(4, '#etkinlik-listesi li');

        $this->client->request('GET', '/etkinlik', ['proje' => $otherProject->getCode()]);
        self::assertSelectorCount(1, '#etkinlik-listesi li');
        self::assertSelectorTextContains('#etkinlik-listesi', 'Başka proje');

        $this->client->request('GET', '/etkinlik', ['kisi' => (string) $this->worker->getId()]);
        self::assertSelectorCount(0, '#etkinlik-listesi li');
    }

    public function testDeletedTaskKeepsItsHistoryReadable(): void
    {
        // Görev silinse de (ileride silme gelirse) proje geçmişinde cümle okunur kalır.
        $log = $this->logs('task.created')[0];
        self::assertNotNull($log->getTask());
        self::assertStringContainsString('#'.$this->task->getNumber(), $log->getSummary());
    }
}
