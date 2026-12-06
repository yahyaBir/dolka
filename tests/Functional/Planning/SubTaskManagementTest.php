<?php

namespace App\Tests\Functional\Planning;

use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Enum\Department;
use App\Enum\WorkStatus;
use App\Service\SubTaskTransitioner;
use App\Tests\Support\DatabaseTestCase;

/** Alt görev ekleme / düzenleme, alt görev sayfası ve işlem düğmeleri. */
final class SubTaskManagementTest extends DatabaseTestCase
{
    private User $admin;
    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->task = $this->makeTask($this->makeProject($this->admin));
        $this->client->loginUser($this->admin);
    }

    private function newUrl(): string
    {
        return '/gorevler/'.$this->task->getId().'/alt-gorevler/yeni';
    }

    private function worker(string $username, ?Department $department = null, bool $active = true): User
    {
        $user = $this->makeUser($username, active: $active)->setDepartment($department);
        $this->em->flush();

        return $user;
    }

    public function testCreateWithAssigneeDefaultsDepartment(): void
    {
        $worker = $this->worker('tornaci', Department::Machining);

        $this->client->request('GET', $this->newUrl());
        self::assertSelectorNotExists('[name="sub_task[position]"]');
        self::assertSelectorNotExists('[name="sub_task[status]"]');
        $this->client->submitForm('Alt görevi ekle', [
            'sub_task[title]' => 'Nozul tornalama',
            'sub_task[assignee]' => (string) $worker->getId(),
            'sub_task[estimatedHours]' => '3.5',
            'sub_task[dueDate]' => '2026-02-15',
        ]);
        self::assertResponseRedirects('/gorevler/'.$this->task->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Nozul tornalama');

        $sub = $this->em->getRepository(SubTask::class)->findOneBy(['title' => 'Nozul tornalama']);
        self::assertSame($worker->getId(), $sub->getAssignee()?->getId());
        self::assertSame(Department::Machining, $sub->getDepartment());
        self::assertSame(3.5, $sub->getEstimatedHours());
        self::assertSame(1, $sub->getPosition());
        self::assertSame(WorkStatus::Todo, $sub->getStatus());
    }

    public function testExplicitDepartmentIsKept(): void
    {
        $worker = $this->worker('tornaci', Department::Machining);
        $this->client->request('GET', $this->newUrl());
        $this->client->submitForm('Alt görevi ekle', [
            'sub_task[title]' => 'Montaj desteği',
            'sub_task[assignee]' => (string) $worker->getId(),
            'sub_task[department]' => Department::Assembly->value,
        ]);
        $sub = $this->em->getRepository(SubTask::class)->findOneBy(['title' => 'Montaj desteği']);
        self::assertSame(Department::Assembly, $sub->getDepartment());
    }

    public function testPositionsIncrease(): void
    {
        $this->makeSubTask($this->task, title: 'İlk');
        $this->client->request('GET', $this->newUrl());
        $this->client->submitForm('Alt görevi ekle', ['sub_task[title]' => 'İkinci']);
        self::assertSame(2, $this->em->getRepository(SubTask::class)->findOneBy(['title' => 'İkinci'])->getPosition());
    }

    public function testNewSubtaskReopensDoneTask(): void
    {
        $this->makeSubTask($this->task, title: 'Bitti', status: WorkStatus::Done);
        self::assertSame(WorkStatus::Done, $this->reload($this->task)->getStatus());

        $this->client->request('GET', $this->newUrl());
        $this->client->submitForm('Alt görevi ekle', ['sub_task[title]' => 'Ek iş']);
        self::assertSame(WorkStatus::InProgress, $this->reload($this->task)->getStatus());
    }

    public function testValidationErrors(): void
    {
        $this->client->request('GET', $this->newUrl());
        $this->client->submitForm('Alt görevi ekle', ['sub_task[estimatedHours]' => '-2']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Alt görev başlığı boş olamaz');
        self::assertSelectorTextContains('main', 'Tahmini süre negatif olamaz');
        self::assertSame(0, $this->em->getRepository(SubTask::class)->count([]));
    }

    public function testInactiveUsersAreNotOfferedAsAssignee(): void
    {
        $this->worker('aktif');
        $this->worker('ayrilan', active: false);

        $crawler = $this->client->request('GET', $this->newUrl());
        $options = $crawler->filter('select[name="sub_task[assignee]"] option')->each(static fn ($o) => $o->text());
        self::assertContains('Aktif Test', $options);
        self::assertNotContains('Ayrilan Test', $options);
    }

    public function testEditKeepsInactiveCurrentAssigneeAndChangesPosition(): void
    {
        $former = $this->worker('ayrilan');
        $sub = $this->makeSubTask($this->task, $former, 'Kesim');
        $former->setActive(false);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/alt-gorevler/'.$sub->getId().'/duzenle');
        self::assertSame((string) $former->getId(), $crawler->filter('select[name="sub_task[assignee]"] option[selected]')->attr('value'));

        $this->client->submitForm('Değişiklikleri kaydet', ['sub_task[title]' => 'Lazer kesim', 'sub_task[position]' => '5']);
        self::assertResponseRedirects('/gorevler/'.$this->task->getId());
        $sub = $this->reload($sub);
        self::assertSame('Lazer kesim', $sub->getTitle());
        self::assertSame(5, $sub->getPosition());
        self::assertSame($former->getId(), $sub->getAssignee()?->getId());
    }

    public function testOutOfRangeNumbersAreRejectedBeforeReachingTheDatabase(): void
    {
        $sub = $this->makeSubTask($this->task, null, 'Kesim');
        $this->client->request('GET', '/alt-gorevler/'.$sub->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', [
            'sub_task[estimatedHours]' => '100000',
            'sub_task[position]' => '99999999999',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'en fazla 9999 saat');
        self::assertSelectorTextContains('main', 'Sıra 0 ile 10000 arasında olmalı');
        self::assertNull($this->reload($sub)->getEstimatedHours());
    }

    // --- Sayfalar ve düğmeler ---

    public function testShowRendersInfoNoteAndHistory(): void
    {
        $worker = $this->worker('usta', Department::Welding);
        $sub = $this->makeSubTask($this->task, $worker, 'Şasi kaynağı');
        $sub->setDepartment(Department::Welding);
        $this->em->flush();

        $this->actAs($worker);
        $transitioner = static::getContainer()->get(SubTaskTransitioner::class);
        $transitioner->apply($sub, 'start', $worker);
        $transitioner->apply($sub, 'hold', $worker, 'Sac malzeme gelmedi');

        $this->client->request('GET', '/alt-gorevler/'.$sub->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Şasi kaynağı');
        self::assertSelectorTextContains('main nav', '#1');
        self::assertSelectorTextContains('[role="note"]', 'Bekleme sebebi');
        self::assertSelectorTextContains('[role="note"]', 'Sac malzeme gelmedi');
        self::assertSelectorTextContains('main', 'Kaynak / Sac işleme');
        self::assertSelectorCount(2, '[data-history] li');
        self::assertSelectorTextContains('[data-history] li:first-child', 'Usta Test');
        self::assertSelectorTextContains('[data-history] li:first-child', 'Devam ediyor');
        self::assertSelectorTextContains('[data-history] li:first-child', 'Beklemede');
        self::assertSelectorTextContains('[data-history] li:first-child', 'Sac malzeme gelmedi');
        self::assertMatchesRegularExpression('/\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}/', $this->client->getCrawler()->filter('[data-history] time')->text());
    }

    public function testShowWithoutHistory(): void
    {
        $sub = $this->makeSubTask($this->task);
        $this->client->request('GET', '/alt-gorevler/'.$sub->getId());
        self::assertSelectorTextContains('main', 'Henüz statü değişikliği yok');
    }

    public function testActionButtonsVisibleOnlyToAssignee(): void
    {
        $assignee = $this->worker('usta');
        $other = $this->worker('komsu');
        $sub = $this->makeSubTask($this->task, $assignee, 'Kesim');
        $projectUrl = '/projeler/'.$this->task->getProject()->getCode();
        $buttons = 'form[action="/alt-gorevler/'.$sub->getId().'/islem/start"]';

        foreach (['/alt-gorevler/'.$sub->getId(), '/gorevler/'.$this->task->getId(), $projectUrl] as $url) {
            $this->client->loginUser($assignee);
            $this->client->request('GET', $url);
            self::assertSelectorExists($buttons, $url);

            $this->client->loginUser($other);
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists($buttons, $url);
        }
        // Başka çalışan hiçbir işlem düğmesi görmez
        self::assertSelectorNotExists('form[action^="/alt-gorevler/'.$sub->getId().'/islem/"]');
    }

    public function testAssigneeCanStartFromSubtaskPage(): void
    {
        $assignee = $this->worker('usta');
        $sub = $this->makeSubTask($this->task, $assignee, 'Kesim');
        $this->client->loginUser($assignee);

        $this->client->request('GET', '/alt-gorevler/'.$sub->getId());
        $this->client->submitForm('Başla');
        self::assertResponseRedirects('/alt-gorevler/'.$sub->getId());
        self::assertSame(WorkStatus::InProgress, $this->reload($sub)->getStatus());
    }

    public function testProjectShowRendersTasksAndSubtasks(): void
    {
        $worker = $this->worker('usta', Department::Assembly);
        $sub = $this->makeSubTask($this->task, $worker, 'Gövde montajı');
        $sub->setDepartment(Department::Assembly)->setDueDate(new \DateTimeImmutable('2020-01-01'));
        $this->em->flush();

        $this->client->request('GET', '/projeler/'.$this->task->getProject()->getCode());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-task="1"]', '0/1 tamamlandı');
        self::assertSelectorTextContains('#alt-gorev-'.$sub->getId(), 'Gövde montajı');
        self::assertSelectorTextContains('#alt-gorev-'.$sub->getId(), 'Usta Test');
        self::assertSelectorTextContains('#alt-gorev-'.$sub->getId(), 'Montaj');
        self::assertSelectorTextContains('#alt-gorev-'.$sub->getId(), 'gecikti');
        self::assertSelectorExists('#alt-gorev-'.$sub->getId().' a[href="/alt-gorevler/'.$sub->getId().'"]');
        self::assertSelectorTextContains('main', 'Alt görev ekle');
    }
}
