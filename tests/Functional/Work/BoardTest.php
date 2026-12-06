<?php

namespace App\Tests\Functional\Work;

use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\Department;
use App\Enum\Priority;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Kanban panosu: ortak pano (/pano) ve proje panosu (/projeler/{kod}/pano). */
final class BoardTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->other = $this->makeUser('kalfa');
    }

    /** @return array<string, list<string>> sütun => kart başlıkları */
    private function boardColumns(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        $columns = [];
        $crawler->filter('[data-board-target="list"]')->each(function ($list) use (&$columns) {
            $columns[$list->attr('data-status')] = $list->filter('[data-card] h3')->each(static fn ($h) => trim($h->text()));
        });

        return $columns;
    }

    /** @return array<string, mixed> */
    private function targetsOf(SubTask $sub, string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        $card = $crawler->filter('[data-card][data-id="'.$sub->getId().'"]');
        self::assertCount(1, $card, 'Kart panoda');

        return json_decode((string) $card->attr('data-targets'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testAnonymousIsRedirected(): void
    {
        $this->client->request('GET', '/pano');
        self::assertResponseRedirects('/giris');
    }

    public function testEmptyBoard(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/pano');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-empty-state]', 'Panoda gösterilecek iş yok');
        self::assertSelectorExists('nav a[href="/pano"][aria-current="page"]', 'Yan menüde Pano etkin');
    }

    public function testCardsAreGroupedIntoStatusColumnsWithoutCancelled(): void
    {
        $task = $this->makeTask($this->makeProject($this->admin, status: ProjectStatus::InProduction));
        foreach (WorkStatus::cases() as $status) {
            $this->makeSubTask($task, $this->worker, 'İş '.$status->label(), $status);
        }
        $done = $this->em->getRepository(SubTask::class)->findOneBy(['title' => 'İş Tamamlandı']);
        $done->markCompleted(new \DateTimeImmutable('-1 day'));
        $this->em->flush();

        $this->client->loginUser($this->worker);
        $columns = $this->boardColumns('/pano');

        self::assertSame(['todo', 'in_progress', 'on_hold', 'review', 'done'], array_keys($columns));
        self::assertSame(['İş Yapılacak'], $columns['todo']);
        self::assertSame(['İş Devam ediyor'], $columns['in_progress']);
        self::assertSame(['İş Beklemede'], $columns['on_hold']);
        self::assertSame(['İş Kontrolde'], $columns['review']);
        self::assertSame(['İş Tamamlandı'], $columns['done']);
        self::assertSelectorTextNotContains('main', 'İş İptal');
    }

    public function testOldDoneWorkAndClosedProjectsAreLeftOut(): void
    {
        $open = $this->makeTask($this->makeProject($this->admin, 'Açık'));
        $old = $this->makeSubTask($open, $this->worker, 'Eski bitmiş', WorkStatus::Done);
        $old->markCompleted(new \DateTimeImmutable('-30 days'));
        $this->makeSubTask($open, $this->worker, 'Yeni iş');

        $cancelledProject = $this->makeProject($this->admin, 'İptal proje', ProjectStatus::Cancelled);
        $this->makeSubTask($this->makeTask($cancelledProject), $this->worker, 'Kapalı proje işi');
        $this->em->flush();

        $this->client->loginUser($this->worker);
        $columns = $this->boardColumns('/pano');
        self::assertSame(['Yeni iş'], array_merge(...array_values($columns)));

        // Proje panosu kapalı projenin işlerini de gösterir ama kartlar taşınamaz.
        $this->client->request('GET', '/projeler/'.$cancelledProject->getCode().'/pano');
        self::assertSelectorTextContains('[data-card]', 'Kapalı proje işi');
        self::assertSelectorExists('[data-card].board-card--locked');
    }

    public function testOpenCardsAreOrderedByPriorityThenDueDate(): void
    {
        $project = $this->makeProject($this->admin);
        $normal = $this->makeTask($project, 'Normal görev');
        $urgent = $this->makeTask($project, 'Acil görev')->setPriority(Priority::Urgent);
        $this->makeSubTask($normal, $this->worker, 'Normal, terminsiz');
        $this->makeSubTask($normal, $this->worker, 'Normal, yakın termin')->setDueDate(new \DateTimeImmutable('+1 day'));
        $this->makeSubTask($urgent, $this->worker, 'Acil iş');
        $this->em->flush();

        $this->client->loginUser($this->worker);
        $columns = $this->boardColumns('/pano');
        self::assertSame(['Acil iş', 'Normal, yakın termin', 'Normal, terminsiz'], $columns['todo']);
    }

    public function testFilters(): void
    {
        $a = $this->makeProject($this->admin, 'A projesi');
        $b = $this->makeProject($this->admin, 'B projesi');
        $this->makeSubTask($this->makeTask($a), $this->worker, 'A usta')->setDepartment(Department::Machining);
        $this->makeSubTask($this->makeTask($a), $this->other, 'A kalfa')->setDepartment(Department::Assembly);
        $this->makeSubTask($this->makeTask($b), $this->worker, 'B usta')->setDepartment(Department::Assembly);
        $this->em->flush();
        $this->client->loginUser($this->worker);

        $all = static fn (array $columns) => array_merge(...array_values($columns));

        self::assertSame(['A usta', 'A kalfa'], $all($this->boardColumns('/pano?proje='.$a->getCode())));
        self::assertSame(['A kalfa', 'B usta'], $all($this->boardColumns('/pano?departman=assembly')));
        self::assertSame(['A usta', 'B usta'], $all($this->boardColumns('/pano?kisi=ben')));
        self::assertSame(['A kalfa'], $all($this->boardColumns('/pano?kisi='.$this->other->getId())));
        self::assertSelectorExists('a[href="/pano"]:contains("Filtreyi temizle")');
        self::assertSame(['A usta'], $all($this->boardColumns('/projeler/'.$a->getCode().'/pano?kisi=ben')));

        // Geçersiz değerler filtre sayılmaz.
        self::assertCount(3, $all($this->boardColumns('/pano?proje=YOK&departman=uzay&kisi=abc')));
        self::assertSelectorTextNotContains('main', 'Filtreyi temizle');
    }

    public function testFilteredEmptyStateMessage(): void
    {
        $this->makeSubTask($this->makeTask($this->makeProject($this->admin)), $this->worker, 'İş');
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/pano?kisi='.$this->other->getId());
        self::assertSelectorTextContains('[data-empty-state]', 'Bu filtreyle eşleşen iş yok');
    }

    public function testWorkerCanOnlyMoveOwnCardsToAllowedColumns(): void
    {
        $task = $this->makeTask($this->makeProject($this->admin));
        $mine = $this->makeSubTask($task, $this->worker, 'Benim', WorkStatus::InProgress);
        $theirs = $this->makeSubTask($task, $this->other, 'Onun', WorkStatus::InProgress);
        $review = $this->makeSubTask($task, $this->worker, 'Kontrolde', WorkStatus::Review);

        $this->client->loginUser($this->worker);
        $targets = $this->targetsOf($mine, '/pano');
        self::assertSame(['on_hold', 'review'], array_keys($targets));
        self::assertSame('Beklet', $targets['on_hold']['label']);
        self::assertTrue($targets['on_hold']['note']);
        self::assertSame('/alt-gorevler/'.$mine->getId().'/islem/submit', $targets['review']['url']);

        self::assertSame([], $this->targetsOf($theirs, '/pano'), 'Başkasının kartı kilitli');
        self::assertSame([], $this->targetsOf($review, '/pano'), 'Onay yöneticide');
        self::assertSelectorExists('[data-card][data-id="'.$theirs->getId().'"][aria-disabled="true"]');
    }

    public function testAdminCanApproveOrRejectFromReviewButNotCancelByDragging(): void
    {
        $task = $this->makeTask($this->makeProject($this->admin));
        $review = $this->makeSubTask($task, $this->worker, 'Kontrolde', WorkStatus::Review);

        $this->client->loginUser($this->admin);
        $targets = $this->targetsOf($review, '/pano');
        self::assertSame(['done' => 'approve', 'in_progress' => 'reject'], array_map(static fn ($t) => basename($t['url']), $targets));
        self::assertTrue($targets['in_progress']['note'], 'Geri göndermek sebep ister');
    }

    public function testDroppingACardPostsTheTransitionAndReturnsToTheBoard(): void
    {
        $sub = $this->makeSubTask($this->makeTask($this->makeProject($this->admin)), $this->worker, 'Kesim');
        $this->client->loginUser($this->worker);

        $crawler = $this->client->request('GET', '/pano');
        $card = $crawler->filter('[data-card][data-id="'.$sub->getId().'"]');
        $start = json_decode((string) $card->attr('data-targets'), true)['in_progress'];

        // Tarayıcıdaki board_controller.js bu formu gönderir.
        $this->client->request('POST', $start['url'], ['_token' => $card->attr('data-token'), 'note' => ''], [], ['HTTP_REFERER' => 'http://localhost/pano?kisi=ben']);
        self::assertResponseRedirects('/pano?kisi=ben', 303);
        self::assertSame(WorkStatus::InProgress, $this->reload($sub)->getStatus());

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'devam ediyor');
    }

    public function testProjectPageLinksToItsBoard(): void
    {
        $project = $this->makeProject($this->admin);
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/projeler/'.$project->getCode());
        self::assertSelectorExists('a[href="/projeler/'.$project->getCode().'/pano"]');

        $this->client->request('GET', '/projeler/'.$project->getCode().'/pano');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $project->getName());
        self::assertSelectorNotExists('select[name="proje"]', 'Proje panosunda proje filtresi yok');
    }
}
