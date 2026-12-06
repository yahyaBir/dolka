<?php

namespace App\Tests\Functional\Work;

use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Genel bakış (/): herkese kendi iş özeti, yöneticiye onay bekleyenler ve gecikenler. */
final class DashboardTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
    }

    public function testWorkerSeesOwnSummaryButNoAdminBlocks(): void
    {
        $task = $this->makeTask($this->makeProject($this->admin));
        $this->makeSubTask($task, $this->worker, 'A');
        $this->makeSubTask($task, $this->worker, 'B');
        $this->makeSubTask($task, $this->worker, 'C', WorkStatus::InProgress);
        $this->makeSubTask($task, $this->worker, 'D', WorkStatus::Review);
        $this->makeSubTask($task, $this->worker, 'E', WorkStatus::Done);

        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Merhaba Usta');

        $items = $crawler->filter('#my-work-summary li')->each(static fn ($li) => preg_replace('/\s+/', ' ', trim($li->text())));
        self::assertSame(['1 Devam ediyor', '2 Yapılacak', '1 Kontrolde (onay bekliyor)'], $items);
        self::assertSame('/islerim', $crawler->selectLink('İşlerime git')->attr('href'));

        self::assertSelectorNotExists('#review-queue');
        self::assertSelectorNotExists('#overdue');
        self::assertSelectorTextNotContains('main', 'Onay bekleyenler');
        self::assertSelectorTextNotContains('main', 'Projeler ve stok burada özetlenecek');
    }

    public function testEmptyStatesForWorkerAndAdmin(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('#my-work-summary', 'Üzerinizde açık iş yok');

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('#my-work-summary', 'Üzerinizde açık iş yok');
        self::assertSelectorTextContains('#review-queue', 'Kontrol bekleyen iş yok');
        self::assertSelectorTextContains('#overdue', 'Termini geçmiş açık proje veya iş yok');
    }

    public function testAdminSeesReviewQueueWithActions(): void
    {
        $project = $this->makeProject($this->admin, 'Kompakt Hat');
        $task = $this->makeTask($project, 'Elektrik panosu');
        $this->makeSubTask($task, $this->worker, 'Pano kablajı', WorkStatus::Review);
        $this->makeSubTask($task, $this->worker, 'Devam eden iş', WorkStatus::InProgress);

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/');
        self::assertSelectorCount(1, '#review-queue li');
        self::assertSelectorTextContains('#review-queue li', 'Pano kablajı');
        self::assertSelectorTextContains('#review-queue li', 'Usta Test');
        self::assertSelectorTextContains('#review-queue li', $project->getCode());
        self::assertSelectorExists('#review-queue li button:contains("Onayla")');
        self::assertSelectorExists('#review-queue li button:contains("Geri gönder")');
        self::assertSelectorTextNotContains('#review-queue', 'Devam eden iş');
    }

    public function testAdminSeesOverdueProjectsAndSubTasks(): void
    {
        $late = $this->makeProject($this->admin, 'Geciken Proje', ProjectStatus::InProduction);
        $late->setDueDate(new \DateTimeImmutable('-5 days'));
        $doneLate = $this->makeProject($this->admin, 'Bitmiş Eski Proje', ProjectStatus::Completed);
        $doneLate->setDueDate(new \DateTimeImmutable('-5 days'));
        $future = $this->makeProject($this->admin, 'Zamanı Var', ProjectStatus::InProduction);
        $future->setDueDate(new \DateTimeImmutable('+5 days'));
        $this->em->flush();

        $task = $this->makeTask($future);
        $lateSub = $this->makeSubTask($task, $this->worker, 'Geciken kesim', WorkStatus::InProgress);
        $lateSub->setDueDate(new \DateTimeImmutable('-1 day'));
        $doneSub = $this->makeSubTask($task, $this->worker, 'Geç bitmiş iş', WorkStatus::Done);
        $doneSub->setDueDate(new \DateTimeImmutable('-1 day'));
        $todaySub = $this->makeSubTask($task, $this->worker, 'Bugün teslim');
        $todaySub->setDueDate(new \DateTimeImmutable('today'));
        $this->em->flush();

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/');

        self::assertSelectorTextContains('#overdue-projects', 'Geciken Proje');
        self::assertSelectorTextContains('#overdue-projects', 'gecikti');
        self::assertSelectorTextNotContains('#overdue-projects', 'Bitmiş Eski Proje');
        self::assertSelectorTextNotContains('#overdue-projects', 'Zamanı Var');

        self::assertSelectorTextContains('#overdue-subtasks', 'Geciken kesim');
        self::assertSelectorTextContains('#overdue-subtasks', 'Usta Test');
        self::assertSelectorTextNotContains('#overdue-subtasks', 'Geç bitmiş iş');
        self::assertSelectorTextNotContains('#overdue-subtasks', 'Bugün teslim');
    }
}
