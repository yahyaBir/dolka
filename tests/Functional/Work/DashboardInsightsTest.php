<?php

namespace App\Tests\Functional\Work;

use App\Entity\StockItem;
use App\Entity\User;
use App\Enum\Department;
use App\Enum\WorkStatus;
use App\Service\StockCountService;
use App\Tests\Support\DatabaseTestCase;

/** Panonun faz 7b blokları: departman yükü, proje ilerlemesi, kritik stok, açık sayımlar, son etkinlikler. */
final class DashboardInsightsTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private User $depo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->depo = $this->makeUser('depocu', User::ROLE_DEPO);
    }

    /** @return list<string> */
    private function rows(string $selector): array
    {
        return $this->client->getCrawler()->filter($selector)->each(static fn ($n) => preg_replace('/\s+/', ' ', trim($n->text())));
    }

    public function testAdminSeesDepartmentLoad(): void
    {
        $this->worker->setDepartment(Department::Assembly);
        $this->em->flush();
        $task = $this->makeTask($this->makeProject($this->admin));

        $this->makeSubTask($task, $this->worker, 'Montaj 1');                       // departman çalışandan: Montaj
        $this->makeSubTask($task, $this->worker, 'Montaj 2', WorkStatus::InProgress);
        $weld = $this->makeSubTask($task, null, 'Kaynak', WorkStatus::OnHold);
        $weld->setDepartment(Department::Welding)->setDueDate(new \DateTimeImmutable('-3 days'));
        $this->makeSubTask($task, null, 'Belirsiz iş');
        $this->makeSubTask($task, $this->worker, 'Bitti', WorkStatus::Done);      // kapalı: sayılmaz
        $this->em->flush();

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/');

        self::assertSame([
            'Kaynak / Sac işleme 0 0 1 0 1 1',
            'Montaj 1 1 0 0 2 0',
            'Departmansız 1 0 0 0 1 0',
        ], $this->rows('#department-load tbody tr'));
    }

    public function testAdminSeesActiveProjectProgress(): void
    {
        $project = $this->makeProject($this->admin, 'Dolum hattı');
        $task = $this->makeTask($project);
        $this->makeSubTask($task, null, 'A', WorkStatus::Done);
        $this->makeSubTask($task, null, 'B');
        $this->makeSubTask($task, null, 'C', WorkStatus::Cancelled);
        $this->makeProject($this->admin, 'Bitmiş', \App\Enum\ProjectStatus::Completed);

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/');

        $rows = $this->rows('#project-progress li');
        self::assertCount(1, $rows, 'yalnızca açık projeler');
        self::assertStringContainsString('Dolum hattı', $rows[0]);
        self::assertStringContainsString('%50', $rows[0]);
    }

    public function testStockBlocksForDepoAndAdminButNotWorker(): void
    {
        $category = $this->makeCategory();
        $this->makeStockItem($category, 'Kritik sac', '2', $this->depo, static fn (StockItem $i) => $i->setCriticalLevel('5'));
        $this->makeStockItem($category, 'Bol sac', '50', $this->depo, static fn (StockItem $i) => $i->setCriticalLevel('5'));
        static::getContainer()->get(StockCountService::class)->open($this->depo, $category, 'Yıl sonu');

        foreach ([$this->depo, $this->admin] as $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', '/');
            $critical = $this->rows('#critical-stock li');
            self::assertCount(1, $critical);
            self::assertStringContainsString('Kritik sac', $critical[0]);
            self::assertCount(1, $this->rows('#open-counts li'));
        }

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('#critical-stock');
        self::assertSelectorNotExists('#open-counts');
        self::assertSelectorNotExists('#department-load');
        self::assertSelectorNotExists('#recent-activity');
    }

    public function testAdminSeesRecentActivity(): void
    {
        $this->makeTask($this->makeProject($this->admin, 'Kapak hattı'), 'Gövde');

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/');

        self::assertSelectorTextContains('#recent-activity', 'Görev eklendi: #1 Gövde');
        self::assertSelectorExists('#recent-activity a[href="/etkinlik"]');
    }
}
