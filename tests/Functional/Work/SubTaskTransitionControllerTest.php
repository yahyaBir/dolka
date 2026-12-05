<?php

namespace App\Tests\Functional\Work;

use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Statü düğmelerinin hedefi (POST app_subtask_transition): CSRF, yetki, geri dönüş. */
final class SubTaskTransitionControllerTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private User $otherWorker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->otherWorker = $this->makeUser('kalfa');
    }

    private function subTask(WorkStatus $status = WorkStatus::Todo, string $title = 'Nozul tornalama'): SubTask
    {
        return $this->makeSubTask($this->makeTask($this->makeProject($this->admin)), $this->worker, $title, $status);
    }

    private function url(SubTask $sub, string $transition): string
    {
        return '/alt-gorevler/'.$sub->getId().'/islem/'.$transition;
    }

    private function statusOf(SubTask $sub): WorkStatus
    {
        return $this->reload($sub)->getStatus();
    }

    private function assertErrorFlash(string $text): void
    {
        self::assertSelectorTextContains('[role="status"].border-danger', $text);
    }

    // --- Çalışan ---

    public function testWorkerStartsAndSubmitsFromMyWork(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);

        $this->client->request('GET', '/islerim');
        $this->client->submitForm('Başla');
        self::assertResponseRedirects('/islerim', 303, 'İşlemin yapıldığı sayfaya döner');
        self::assertSame(WorkStatus::InProgress, $this->statusOf($sub));

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"].border-ok', 'Nozul tornalama');

        $this->client->submitForm('Kontrole gönder');
        self::assertResponseRedirects('/islerim', 303);
        self::assertSame(WorkStatus::Review, $this->statusOf($sub));
    }

    public function testWorkerHoldsWithReasonAndResumes(): void
    {
        $sub = $this->subTask(WorkStatus::InProgress);
        $this->client->loginUser($this->worker);

        $this->client->request('GET', '/islerim');
        $this->client->submitForm('Beklet', ['note' => 'Malzeme gelmedi']);
        self::assertSame(WorkStatus::OnHold, $this->statusOf($sub));

        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-status-note]', 'Malzeme gelmedi');

        $this->client->submitForm('Devam et');
        self::assertSame(WorkStatus::InProgress, $this->statusOf($sub));
    }

    public function testInvalidCsrfTokenChangesNothing(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);

        $this->client->request('POST', $this->url($sub, 'start'), ['_token' => 'sahte'], [], ['HTTP_REFERER' => 'http://localhost/islerim']);
        self::assertResponseRedirects('/islerim', 303);
        self::assertSame(WorkStatus::Todo, $this->statusOf($sub));

        $this->client->followRedirect();
        $this->assertErrorFlash('Oturum süresi dolmuş olabilir');
    }

    public function testMissingCsrfTokenChangesNothingAndFallsBackToSubTaskPage(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);

        $this->client->request('POST', $this->url($sub, 'start'));
        self::assertResponseRedirects('/alt-gorevler/'.$sub->getId(), 303, 'Referer yoksa alt görev sayfasına döner');
        self::assertSame(WorkStatus::Todo, $this->statusOf($sub));
    }

    public function testExternalRefererIsIgnored(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);

        $this->client->request('POST', $this->url($sub, 'start'), [], [], ['HTTP_REFERER' => 'https://evil.example/islerim']);
        self::assertResponseRedirects('/alt-gorevler/'.$sub->getId(), 303);

        $this->client->request('POST', $this->url($sub, 'start'), [], [], ['HTTP_REFERER' => 'http://localhost//evil.example/x']);
        self::assertResponseRedirects('/alt-gorevler/'.$sub->getId(), 303, 'Protokolsüz "//" yolu başka siteye gider, kabul edilmez');
    }

    public function testHttpsRefererBehindProxyReturnsToSamePage(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);

        // Proxy TLS'i sonlandırır: uygulama isteği http olarak görür, tarayıcı https referer gönderir.
        $this->client->request('POST', $this->url($sub, 'start'), [], [], ['HTTP_REFERER' => 'https://localhost/islerim?durum=acik']);
        self::assertResponseRedirects('/islerim?durum=acik', 303);
    }

    public function testOtherWorkerCannotChangeSomeoneElsesSubTask(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/islerim');
        $form = $crawler->selectButton('Başla')->form(); // geçerli token (aynı oturum)

        // Aynı tarayıcı oturumunda başka bir çalışan giriş yapmış olsun
        $this->client->loginUser($this->otherWorker);
        $this->client->submit($form);
        self::assertResponseRedirects('/islerim', 303);
        self::assertSame(WorkStatus::Todo, $this->statusOf($sub));

        $this->client->followRedirect();
        $this->assertErrorFlash('şu anda yapılamaz');
    }

    public function testReassignedSubTaskCannotBeStartedFromStalePage(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');

        $fresh = $this->reload($sub);
        $fresh->setAssignee($this->em->find(User::class, $this->otherWorker->getId()));
        $this->em->flush();

        $this->client->submitForm('Başla');
        self::assertSame(WorkStatus::Todo, $this->statusOf($sub));
        $this->client->followRedirect();
        $this->assertErrorFlash('şu anda yapılamaz');
    }

    public function testWorkerCannotApproveOwnWork(): void
    {
        $sub = $this->subTask(WorkStatus::Review);
        // Çalışanın sayfasında Onayla düğmesi yok; geçerli token'ı yönetici oturumundan alıp çalışana geçiyoruz.
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/');
        $form = $crawler->selectButton('Onayla')->form();

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');
        self::assertSelectorNotExists('button:contains("Onayla")');

        $this->client->submit($form);
        self::assertSame(WorkStatus::Review, $this->statusOf($sub));
        $this->client->followRedirect();
        $this->assertErrorFlash('şu anda yapılamaz');
    }

    public function testUnknownTransitionShowsErrorInsteadOf500(): void
    {
        $sub = $this->subTask();
        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/islerim');
        $form = $crawler->selectButton('Başla')->form();

        $this->client->request('POST', $this->url($sub, 'teleport'), ['_token' => $form->get('_token')->getValue()], [], ['HTTP_REFERER' => 'http://localhost/islerim']);
        self::assertResponseRedirects('/islerim', 303);
        self::assertSame(WorkStatus::Todo, $this->statusOf($sub));
        $this->client->followRedirect();
        $this->assertErrorFlash('Bilinmeyen işlem');
    }

    public function testAnonymousIsSentToLogin(): void
    {
        $sub = $this->subTask();
        $this->client->request('POST', $this->url($sub, 'start'));
        self::assertResponseRedirects('/giris');
        self::assertSame(WorkStatus::Todo, $this->statusOf($sub));
    }

    // --- Yönetici ---

    public function testAdminApprovesFromDashboard(): void
    {
        $sub = $this->subTask(WorkStatus::Review);
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/');
        $this->client->submitForm('Onayla');
        self::assertResponseRedirects('/', 303);
        $done = $this->reload($sub);
        self::assertSame(WorkStatus::Done, $done->getStatus());
        self::assertNotNull($done->getCompletedAt());

        $this->client->followRedirect();
        self::assertSelectorTextContains('#review-queue', 'Kontrol bekleyen iş yok');
    }

    public function testAdminRejectWithoutNoteIsRefused(): void
    {
        $sub = $this->subTask(WorkStatus::Review);
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/');
        $this->client->submitForm('Geri gönder', ['note' => '   ']);
        self::assertSame(WorkStatus::Review, $this->statusOf($sub));
        $this->client->followRedirect();
        $this->assertErrorFlash('açıklama yazın');
    }

    public function testAdminRejectWithNoteSendsBackAndWorkerSeesReason(): void
    {
        $sub = $this->subTask(WorkStatus::Review);
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/');
        $this->client->submitForm('Geri gönder', ['note' => 'Ölçü tutmuyor, 0,2 mm büyük']);
        $rejected = $this->reload($sub);
        self::assertSame(WorkStatus::InProgress, $rejected->getStatus());
        self::assertSame('Ölçü tutmuyor, 0,2 mm büyük', $rejected->getStatusNote());

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');
        self::assertSelectorTextContains('[data-status-note]', 'Geri gönderildi');
        self::assertSelectorTextContains('[data-status-note]', 'Ölçü tutmuyor, 0,2 mm büyük');
    }
}
