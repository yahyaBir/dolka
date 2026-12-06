<?php

namespace App\Tests\Functional\Planning;

use App\Entity\Project;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Yöneticinin proje listeleme, ekleme ve düzenleme akışları. */
final class ProjectManagementTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->client->loginUser($this->admin);
    }

    // --- Ekleme ---

    public function testCreateProjectAssignsCodeAndRedirectsToShow(): void
    {
        $type = $this->makeMachineType('Rotary Line');
        $manager = $this->makeUser('sefi');

        $this->client->request('GET', '/projeler/yeni');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('select[name="project[status]"]', 'Yeni projede durum seçilmez');

        $this->client->submitForm('Projeyi oluştur', [
            'project[name]' => 'Rotary dolum hattı',
            'project[customer]' => 'Akdeniz Gıda',
            'project[machineType]' => (string) $type->getId(),
            'project[manager]' => (string) $manager->getId(),
            'project[startDate]' => '2026-01-10',
            'project[dueDate]' => '2026-03-01',
            'project[description]' => 'Sıvı sabun için',
        ]);

        $project = $this->em->getRepository(Project::class)->findOneBy(['name' => 'Rotary dolum hattı']);
        self::assertNotNull($project);
        self::assertMatchesRegularExpression('/^PRJ-\d{4}-001$/', $project->getCode());
        self::assertResponseRedirects('/projeler/'.$project->getCode());
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        self::assertSame('Akdeniz Gıda', $project->getCustomer());
        self::assertSame($type->getId(), $project->getMachineType()?->getId());
        self::assertSame($manager->getId(), $project->getManager()?->getId());
        self::assertSame('2026-03-01', $project->getDueDate()?->format('Y-m-d'));
        self::assertSame(ProjectStatus::Planning, $project->getStatus());
        self::assertSame($this->admin->getId(), $project->getCreatedBy()->getId());

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', $project->getCode().' oluşturuldu.');
        self::assertSelectorTextContains('h1', 'Rotary dolum hattı');
        self::assertSelectorTextContains('main', 'Bu projede henüz görev yok');
    }

    public function testSecondProjectGetsNextSequence(): void
    {
        $first = $this->makeProject($this->admin, 'Birinci');
        $this->client->request('GET', '/projeler/yeni');
        $this->client->submitForm('Projeyi oluştur', ['project[name]' => 'İkinci']);

        $second = $this->em->getRepository(Project::class)->findOneBy(['name' => 'İkinci']);
        self::assertSame($first->getCodeSequence() + 1, $second->getCodeSequence());
    }

    public function testEmptyNameIsRejected(): void
    {
        $this->client->request('GET', '/projeler/yeni');
        $this->client->submitForm('Projeyi oluştur');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Proje adı boş olamaz');
        self::assertSame(0, $this->em->getRepository(Project::class)->count([]));
    }

    public function testDueDateBeforeStartIsRejected(): void
    {
        $this->client->request('GET', '/projeler/yeni');
        $this->client->submitForm('Projeyi oluştur', [
            'project[name]' => 'Ters tarihli',
            'project[startDate]' => '2026-05-10',
            'project[dueDate]' => '2026-05-01',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Termin, başlangıç tarihinden önce olamaz.');
    }

    public function testInactiveMachineTypesAndUsersAreNotOffered(): void
    {
        $this->makeMachineType('Rotary Line');
        $this->makeMachineType('Eski Hat', active: false);
        $this->makeUser('ayrilan', active: false);

        $crawler = $this->client->request('GET', '/projeler/yeni');
        $types = $crawler->filter('select[name="project[machineType]"] option')->each(static fn ($o) => $o->text());
        self::assertContains('Rotary Line', $types);
        self::assertNotContains('Eski Hat', $types);

        $managers = $crawler->filter('select[name="project[manager]"] option')->each(static fn ($o) => $o->text());
        self::assertContains('Patron Test', $managers);
        self::assertNotContains('Ayrilan Test', $managers);
    }

    public function testEditKeepsCurrentInactiveMachineType(): void
    {
        $this->makeMachineType('Rotary Line');
        $old = $this->makeMachineType('Eski Hat', active: false);
        $this->makeMachineType('Başka Pasif', active: false);
        $project = $this->makeProject($this->admin)->setMachineType($old);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/projeler/'.$project->getCode().'/duzenle');
        $types = $crawler->filter('select[name="project[machineType]"] option')->each(static fn ($o) => $o->text());
        self::assertContains('Eski Hat', $types);
        self::assertContains('Rotary Line', $types);
        self::assertNotContains('Başka Pasif', $types);
        self::assertSame((string) $old->getId(), $crawler->filter('select[name="project[machineType]"] option[selected]')->attr('value'));
    }

    // --- Düzenleme ---

    public function testEditChangesFieldsAndStatus(): void
    {
        $project = $this->makeProject($this->admin, 'Eski ad');
        $this->client->request('GET', '/projeler/'.$project->getCode().'/duzenle');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Değişiklikleri kaydet', [
            'project[name]' => 'Yeni ad',
            'project[status]' => ProjectStatus::OnHold->value,
        ]);
        self::assertResponseRedirects('/projeler/'.$project->getCode());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'güncellendi');

        $project = $this->reload($project);
        self::assertSame('Yeni ad', $project->getName());
        self::assertSame(ProjectStatus::OnHold, $project->getStatus());
    }

    public function testCannotCompleteProjectWithOpenWork(): void
    {
        $project = $this->makeProject($this->admin, status: ProjectStatus::InProduction);
        $task = $this->makeTask($project);
        $this->makeSubTask($task, title: 'Bitti', status: WorkStatus::Done);
        $this->makeSubTask($task, title: 'İptal', status: WorkStatus::Cancelled);
        $open = $this->makeSubTask($task, title: 'Açık', status: WorkStatus::Review);
        $edit = '/projeler/'.$project->getCode().'/duzenle';

        $this->client->request('GET', $edit);
        $this->client->submitForm('Değişiklikleri kaydet', ['project[status]' => ProjectStatus::Completed->value]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bitmemiş 1 alt görev varken proje tamamlanamaz');
        self::assertSame(ProjectStatus::InProduction, $this->reload($project)->getStatus());

        // İş bitince tamamlanabilir.
        $this->em->getConnection()->executeStatement('UPDATE sub_task SET status = ? WHERE id = ?', [WorkStatus::Done->value, $open->getId()]);
        $this->client->request('GET', $edit);
        $this->client->submitForm('Değişiklikleri kaydet', ['project[status]' => ProjectStatus::Completed->value]);
        self::assertResponseRedirects('/projeler/'.$project->getCode());
    }

    public function testEditWithInvalidDataReturns422(): void
    {
        $project = $this->makeProject($this->admin);
        $this->client->request('GET', '/projeler/'.$project->getCode().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['project[name]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Test Projesi', $this->reload($project)->getName());
    }

    // --- Liste ---

    public function testListShowsOpenProjectsByDefault(): void
    {
        $this->makeProject($this->admin, 'Planlanan');
        $this->makeProject($this->admin, 'Üretimdeki', ProjectStatus::InProduction);
        $this->makeProject($this->admin, 'Teslim edilen', ProjectStatus::Completed);

        $this->client->request('GET', '/projeler');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, 'table tbody tr');
        self::assertAnySelectorTextContains('table td', 'Planlanan');
        self::assertAnySelectorTextNotContains('table td', 'Teslim edilen');
        self::assertSelectorTextContains('main', 'Proje ekle');
    }

    public function testStatusFilter(): void
    {
        $this->makeProject($this->admin, 'Planlanan');
        $this->makeProject($this->admin, 'Teslim edilen', ProjectStatus::Completed);

        $this->client->request('GET', '/projeler?durum=completed');
        self::assertSelectorCount(1, 'table tbody tr');
        self::assertSelectorTextContains('table tbody', 'Teslim edilen');

        $this->client->request('GET', '/projeler?durum=all');
        self::assertSelectorCount(2, 'table tbody tr');

        $this->client->request('GET', '/projeler?durum=uydurma');
        self::assertSelectorCount(1, 'table tbody tr');
    }

    public function testSearchByCodeNameOrCustomer(): void
    {
        $a = $this->makeProject($this->admin, 'Rotary hat');
        $b = $this->makeProject($this->admin, 'Kompakt hat');
        $b->setCustomer('Ege Kozmetik');
        $this->em->flush();

        $this->client->request('GET', '/projeler?q=ROTARY');
        self::assertSelectorCount(1, 'table tbody tr');
        self::assertSelectorTextContains('table tbody', 'Rotary hat');

        $this->client->request('GET', '/projeler?q=ege');
        self::assertSelectorCount(1, 'table tbody tr');
        self::assertSelectorTextContains('table tbody', 'Kompakt hat');

        $this->client->request('GET', '/projeler?q='.strtolower($a->getCode()));
        self::assertSelectorCount(1, 'table tbody tr');
        self::assertSelectorTextContains('table tbody', 'Rotary hat');
    }

    public function testSearchTreatsWildcardsAsText(): void
    {
        $this->makeProject($this->admin, 'Rotary hat');
        $this->makeProject($this->admin, 'Dolum %50 hızlı');

        $this->client->request('GET', '/projeler?q='.urlencode('%'));
        self::assertSelectorCount(1, 'table tbody tr', '"%" her şeyle eşleşmemeli');
        self::assertSelectorTextContains('table tbody', 'Dolum %50');

        $this->client->request('GET', '/projeler?q=_');
        self::assertSelectorNotExists('table tbody tr', '"_" tek karakter joker olarak çalışmamalı');
    }

    public function testEmptyStates(): void
    {
        $this->client->request('GET', '/projeler?durum=all');
        self::assertSelectorTextContains('main', 'Henüz proje yok');

        $this->client->request('GET', '/projeler?q=hicbiri');
        self::assertSelectorTextContains('main', 'Aramaya uyan proje yok');
    }
}
