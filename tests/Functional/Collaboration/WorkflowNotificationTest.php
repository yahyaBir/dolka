<?php

namespace App\Tests\Functional\Collaboration;

use App\Entity\Notification;
use App\Entity\StockItem;
use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** İş akışı bildirimleri: atama, kontrole gelme, onay, geri gönderme, kritik stok. */
final class WorkflowNotificationTest extends DatabaseTestCase
{
    private User $admin;
    private User $admin2;
    private User $worker;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->admin2 = $this->makeUser('mudur', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->other = $this->makeUser('kalfa');
    }

    /** @return list<Notification> */
    private function of(User $user, ?string $type = null): array
    {
        $this->em->clear();

        return $this->em->getRepository(Notification::class)->findBy(['recipient' => $user->getId()] + (null === $type ? [] : ['type' => $type]), ['id' => 'ASC']);
    }

    private function subTask(WorkStatus $status = WorkStatus::Todo): SubTask
    {
        return $this->makeSubTask($this->makeTask($this->makeProject($this->admin)), $this->worker, 'Kesim', $status);
    }

    public function testAssigningNotifiesTheNewAssigneeOnly(): void
    {
        $sub = $this->subTask();
        self::assertSame([], $this->of($this->worker), 'test hazırlığındaki (oturumsuz) atama bildirmez');

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/alt-gorevler/'.$sub->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['sub_task[assignee]' => (string) $this->other->getId()]);

        $n = $this->of($this->other, Notification::TYPE_ASSIGNED);
        self::assertCount(1, $n);
        self::assertSame($this->admin->getId(), $n[0]->getActor()?->getId());
        self::assertSame($sub->getId(), $n[0]->getSubTask()?->getId());

        $this->client->request('GET', '/alt-gorevler/'.$sub->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['sub_task[title]' => 'Lazer kesim']);
        self::assertCount(1, $this->of($this->other), 'sorumlu değişmediyse yeni bildirim yok');

        $this->client->request('GET', '/alt-gorevler/'.$sub->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['sub_task[assignee]' => (string) $this->admin->getId()]);
        self::assertSame([], $this->of($this->admin), 'kendine atayan bildirim almaz');
    }

    public function testSubmittingForReviewNotifiesEveryAdmin(): void
    {
        $sub = $this->subTask(WorkStatus::InProgress);
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/islerim');
        $this->client->submitForm('Kontrole gönder');

        foreach ([$this->admin, $this->admin2] as $admin) {
            $n = $this->of($admin, Notification::TYPE_REVIEW);
            self::assertCount(1, $n);
            self::assertSame($this->worker->getId(), $n[0]->getActor()?->getId());
        }
        self::assertSame([], $this->of($this->worker));

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/bildirimler');
        self::assertSelectorTextContains('[data-type="review"]', 'Usta Test bir işi kontrole gönderdi');
        self::assertSelectorTextContains('[data-type="review"]', 'Kesim');
        $this->client->clickLink('bir işi kontrole gönderdi');
        self::assertResponseRedirects('/alt-gorevler/'.$sub->getId());
    }

    public function testApprovalAndReturnNotifyTheAssignee(): void
    {
        // İkisi de baştan: of() EntityManager'ı temizler, sonra kurulan proje eski kullanıcı nesnesini tanımaz.
        $this->subTask(WorkStatus::Review);
        $this->subTask(WorkStatus::Review);
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/');
        $this->client->submitForm('Geri gönder', ['note' => 'Ölçü tutmuyor']);

        $returned = $this->of($this->worker, Notification::TYPE_RETURNED);
        self::assertCount(1, $returned);
        self::assertSame('Ölçü tutmuyor', $returned[0]->getNote());

        $this->client->request('GET', '/');
        $this->client->submitForm('Onayla');
        self::assertCount(1, $this->of($this->worker, Notification::TYPE_APPROVED));

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/bildirimler');
        self::assertSelectorTextContains('[data-type="returned"]', 'işini geri gönderdi');
        self::assertSelectorTextContains('[data-type="returned"]', 'Ölçü tutmuyor');
        self::assertSelectorTextContains('[data-type="approved"]', 'işini onayladı');
    }

    public function testStockDroppingToCriticalNotifiesStockKeepers(): void
    {
        $depo = $this->makeUser('depocu', User::ROLE_DEPO);
        $depo2 = $this->makeUser('depocu2', User::ROLE_DEPO);
        $this->makeStockItem($this->makeCategory(), 'DKP sac', '10', $depo, static fn (StockItem $i) => $i->setCriticalLevel('5'));

        $this->client->loginUser($depo);
        $this->client->request('GET', '/stok/SAC-0001/hareket/cikis');
        $this->client->submitForm('Çıkışı kaydet', ['quantity' => '4']);
        self::assertSame([], $this->of($depo2), '10 → 6: kritik üstünde');

        $this->client->request('GET', '/stok/SAC-0001/hareket/cikis');
        $this->client->submitForm('Çıkışı kaydet', ['quantity' => '2']);
        $n = $this->of($depo2, Notification::TYPE_CRITICAL_STOCK);
        self::assertCount(1, $n, '6 → 4: kritik seviyeye indi');
        self::assertSame([], $this->of($depo), 'çıkışı yapan bildirim almaz');
        self::assertSame([], $this->of($this->admin), 'depo sorumlusu varken yöneticiye gitmez');

        $this->client->request('GET', '/stok/SAC-0001/hareket/cikis');
        $this->client->submitForm('Çıkışı kaydet', ['quantity' => '1']);
        self::assertCount(1, $this->of($depo2), 'zaten kritikteyken tekrar bildirmez');

        $this->client->loginUser($depo2);
        $this->client->request('GET', '/bildirimler');
        self::assertSelectorTextContains('[data-type="critical_stock"]', 'SAC-0001 DKP sac');
        $this->client->clickLink('Stok kritik seviyede');
        self::assertResponseRedirects('/stok/SAC-0001');
    }
}
