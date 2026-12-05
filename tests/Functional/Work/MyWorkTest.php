<?php

namespace App\Tests\Functional\Work;

use App\Entity\User;
use App\Enum\Department;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** İşlerim (/islerim): çalışanın kendi açık alt görevleri. */
final class MyWorkTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/islerim');
        self::assertResponseRedirects('/giris');
    }

    public function testEmptyState(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'İşlerim');
        self::assertSelectorTextContains('[data-empty-state]', 'Şu an üzerinizde açık iş yok');
        self::assertSelectorNotExists('#recently-done');
    }

    public function testShowsOnlyOwnOpenSubTasksGroupedByStatus(): void
    {
        $project = $this->makeProject($this->admin, 'Rotary Dolum Hattı');
        $task = $this->makeTask($project, 'Şasi imalatı');
        $other = $this->makeUser('kalfa');

        $todo = $this->makeSubTask($task, $this->worker, 'Profil kesimi');
        $todo->setDepartment(Department::Welding)->setDueDate(new \DateTimeImmutable('-2 days'));
        $this->em->flush();
        $this->makeSubTask($task, $this->worker, 'Kaynak dikişi', WorkStatus::InProgress);
        $this->makeSubTask($task, $this->worker, 'Boya öncesi kontrol', WorkStatus::Review);
        $this->makeSubTask($task, $this->worker, 'Taşlama', WorkStatus::OnHold);
        $this->makeSubTask($task, $this->worker, 'Eski iş', WorkStatus::Done);
        $this->makeSubTask($task, $this->worker, 'İptal iş', WorkStatus::Cancelled);
        $this->makeSubTask($task, $other, 'Kalfanın işi');
        $this->makeSubTask($task, null, 'Atanmamış iş');

        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/islerim');
        self::assertResponseIsSuccessful();

        // Bölüm sırası
        self::assertSame(
            ['Devam ediyor', 'Yapılacak', 'Kontrolde (onay bekliyor)', 'Beklemede'],
            $crawler->filter('main section h2')->each(static fn ($h) => trim(preg_replace('/\s*\d+$/', '', trim($h->text())))),
        );
        self::assertSelectorTextContains('#section-in_progress + ul', 'Kaynak dikişi');
        self::assertSelectorTextContains('#section-todo + ul', 'Profil kesimi');
        self::assertSelectorTextContains('#section-review + ul', 'Boya öncesi kontrol');
        self::assertSelectorTextContains('#section-on_hold + ul', 'Taşlama');
        self::assertSelectorCount(4, 'main section article');

        // Kart içeriği: proje kodu + adı, görev, departman, geciken termin
        self::assertSelectorTextContains('#section-todo + ul article', $project->getCode());
        self::assertSelectorTextContains('#section-todo + ul article', 'Rotary Dolum Hattı');
        self::assertSelectorTextContains('#section-todo + ul article', 'Şasi imalatı');
        self::assertSelectorTextContains('#section-todo + ul article', 'Kaynak / Sac işleme');
        self::assertSelectorTextContains('#section-todo + ul article .overdue', 'gecikti');

        // Başkasının, atanmamış ve kapalı işler görünmez (kapalılar yalnızca "Son tamamlananlar"da)
        $sections = $crawler->filter('main section')->text();
        foreach (['Kalfanın işi', 'Atanmamış iş', 'Eski iş', 'İptal iş'] as $hidden) {
            self::assertStringNotContainsString($hidden, $sections);
        }
        self::assertSelectorTextContains('#recently-done', 'Eski iş');
        self::assertSelectorTextNotContains('#recently-done', 'İptal iş');
        self::assertSelectorTextNotContains('main', 'Kalfanın işi');

        // Uygun düğmeler: yapılacakta "Başla", çalışanda onay düğmesi yok
        self::assertSelectorTextContains('#section-todo + ul', 'Başla');
        self::assertSelectorNotExists('button:contains("Onayla")');
        self::assertSelectorTextContains('#section-review + ul', 'Yönetici onayı bekleniyor');
    }

    public function testHoldReasonIsShownOnCard(): void
    {
        $sub = $this->makeSubTask($this->makeTask($this->makeProject($this->admin)), $this->worker, 'Taşlama', WorkStatus::OnHold);
        $sub->setStatusNote('Disk bitti');
        $this->em->flush();

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');
        self::assertSelectorTextContains('[data-status-note]', 'Bekleme sebebi');
        self::assertSelectorTextContains('[data-status-note]', 'Disk bitti');
    }

    public function testOnlyRecentlyDoneShowsNoEmptyStateButCollapsedList(): void
    {
        $this->makeSubTask($this->makeTask($this->makeProject($this->admin)), $this->worker, 'Bitmiş iş', WorkStatus::Done);

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');
        self::assertSelectorExists('[data-empty-state]');
        self::assertSelectorTextContains('details#recently-done summary', 'Son tamamlananlar');
        self::assertSelectorTextContains('details#recently-done', 'Bitmiş iş');
    }
}
