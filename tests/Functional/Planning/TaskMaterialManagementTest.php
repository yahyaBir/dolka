<?php

namespace App\Tests\Functional\Planning;

use App\Entity\Category;
use App\Entity\StockItem;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\TaskMaterial;
use App\Entity\User;
use App\Enum\Unit;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Göreve malzeme ekleme / düzenleme / kaldırma ve görev sayfasındaki malzeme listesi. */
final class TaskMaterialManagementTest extends DatabaseTestCase
{
    private User $admin;
    private User $clerk;
    private Task $task;
    private SubTask $subTask;
    private Category $sac;
    private StockItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $this->task = $this->makeTask($this->makeProject($this->admin));
        $this->subTask = $this->makeSubTask($this->task, null, 'Gövde kaynağı');
        $this->sac = $this->makeCategory('Sac', 'SAC', [], Unit::Kilogram);
        $this->item = $this->makeStockItem($this->sac, 'DKP 2mm', '20', $this->clerk, static fn (StockItem $i) => $i->setUnit(Unit::Kilogram));
    }

    private function newUrl(): string
    {
        return '/gorevler/'.$this->task->getId().'/malzemeler/yeni';
    }

    /** @return list<TaskMaterial> */
    private function materials(): array
    {
        $this->em->clear();

        return $this->em->getRepository(TaskMaterial::class)->findBy([], ['id' => 'ASC']);
    }

    private function submitNew(array $values): void
    {
        $this->client->request('GET', $this->newUrl());
        $this->client->submitForm('Malzemeyi ekle', $values + [
            'task_material[item]' => (string) $this->item->getId(),
            'task_material[subTask]' => (string) $this->subTask->getId(),
            'task_material[plannedQuantity]' => '1',
        ]);
    }

    public function testDepoAddsMaterial(): void
    {
        $this->client->loginUser($this->clerk);
        $this->submitNew(['task_material[plannedQuantity]' => '12,5', 'task_material[note]' => 'Yan paneller']);

        self::assertResponseRedirects('/gorevler/'.$this->task->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('#malzemeler', 'DKP 2mm');
        self::assertSelectorTextContains('#malzemeler', 'Bekliyor');

        $materials = $this->materials();
        self::assertCount(1, $materials);
        self::assertSame('12.500', $materials[0]->getPlannedQuantity());
        self::assertSame('Yan paneller', $materials[0]->getNote());
        self::assertSame($this->subTask->getId(), $materials[0]->getSubTask()->getId());
        self::assertSame($this->clerk->getId(), $materials[0]->getCreatedBy()->getId());
    }

    public function testDuplicateItemOnSameSubTaskIsRejected(): void
    {
        $this->makeMaterial($this->subTask, $this->item, '2');
        $this->client->loginUser($this->clerk);
        $this->submitNew([]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Bu kart bu alt görevde zaten var; miktarını düzenleyin.');
        self::assertCount(1, $this->materials());
    }

    public function testInactiveItemIsNotOffered(): void
    {
        $passive = $this->makeStockItem($this->sac, 'Eski sac', '5', $this->clerk);
        $passive->setActive(false);
        $this->em->flush();

        $this->client->loginUser($this->clerk);
        $this->client->request('GET', $this->newUrl());
        self::assertSelectorExists('select[name="task_material[item]"] option[value="'.$this->item->getId().'"]');
        self::assertSelectorNotExists('select[name="task_material[item]"] option[value="'.$passive->getId().'"]');
    }

    public function testSubTaskFromAnotherTaskIsRejected(): void
    {
        $other = $this->makeSubTask($this->makeTask($this->task->getProject(), 'Başka görev'), null, 'Başka iş');
        $done = $this->makeSubTask($this->task, null, 'Bitmiş iş', WorkStatus::Done);

        $this->client->loginUser($this->clerk);
        $crawler = $this->client->request('GET', $this->newUrl());
        $options = $crawler->filter('select[name="task_material[subTask]"] option')->each(static fn ($o) => $o->attr('value'));
        self::assertContains((string) $this->subTask->getId(), $options);
        self::assertNotContains((string) $other->getId(), $options);
        self::assertNotContains((string) $done->getId(), $options);

        $form = $crawler->selectButton('Malzemeyi ekle')->form();
        $form['task_material[subTask]']->disableValidation()->setValue((string) $other->getId());
        $form['task_material[item]'] = (string) $this->item->getId();
        $form['task_material[plannedQuantity]'] = '1';
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->materials());
    }

    public function testFractionalQuantityRejectedForPieceUnit(): void
    {
        $bolt = $this->makeStockItem($this->makeCategory('Bağlantı', 'BAG'), 'M8 civata', '100', $this->clerk);
        $this->client->loginUser($this->clerk);
        $this->submitNew(['task_material[item]' => (string) $bolt->getId(), 'task_material[plannedQuantity]' => '2,5']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'küsuratlı olamaz');

        $this->submitNew(['task_material[plannedQuantity]' => '0']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'sıfırdan büyük');
        self::assertCount(0, $this->materials());
    }

    public function testDepoEditsAndRemovesPendingMaterial(): void
    {
        $m = $this->makeMaterial($this->subTask, $this->item, '2');
        $this->client->loginUser($this->clerk);

        $this->client->request('GET', '/malzemeler/'.$m->getId().'/duzenle');
        $this->client->submitForm('Kaydet', ['task_material[plannedQuantity]' => '7']);
        self::assertResponseRedirects('/gorevler/'.$this->task->getId());
        self::assertSame('7.000', $this->materials()[0]->getPlannedQuantity());

        $crawler = $this->client->request('GET', '/gorevler/'.$this->task->getId());
        $this->client->submit($crawler->filter('#malzemeler form[action$="/kaldir"]')->form());
        self::assertResponseRedirects('/gorevler/'.$this->task->getId());
        self::assertCount(0, $this->materials());
    }

    public function testConsumedMaterialCannotBeEditedOrRemoved(): void
    {
        $m = $this->makeMaterial($this->subTask, $this->item, '2');
        $m->markConsumed('2', $this->admin, new \DateTimeImmutable());
        $this->em->flush();
        $this->client->loginUser($this->clerk);

        $this->client->request('GET', '/malzemeler/'.$m->getId().'/duzenle');
        self::assertResponseRedirects('/gorevler/'.$this->task->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Tamamlanmış ya da iptal edilmiş alt görevin malzemesi değiştirilemez.');

        $this->client->request('POST', '/malzemeler/'.$m->getId().'/kaldir', ['_token' => 'x']);
        self::assertCount(1, $this->materials());
        self::assertSelectorNotExists('#malzemeler form[action$="/kaldir"]');
    }

    public function testWorkerCannotManageMaterials(): void
    {
        $this->item->setPrice('150.00', $this->item->getCurrency(), new \DateTimeImmutable());
        $this->em->flush();
        $m = $this->makeMaterial($this->subTask, $this->item, '2');
        $worker = $this->makeUser('usta');
        $this->client->loginUser($worker);

        $this->client->request('GET', $this->newUrl());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/malzemeler/'.$m->getId().'/duzenle');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/malzemeler/'.$m->getId().'/kaldir');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/gorevler/'.$this->task->getId());
        self::assertSelectorTextContains('#malzemeler', 'DKP 2mm');
        self::assertSelectorNotExists('#malzemeler a[href$="/malzemeler/yeni"]');
        self::assertStringNotContainsString('150', $this->client->getCrawler()->filter('#malzemeler')->text());
    }

    public function testShortageBadgeShown(): void
    {
        $this->makeMaterial($this->subTask, $this->item, '25');
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/gorevler/'.$this->task->getId());

        self::assertSelectorTextContains('#malzemeler', 'Stok yetersiz');
    }

    public function testSubTaskPageListsItsMaterials(): void
    {
        $this->makeMaterial($this->subTask, $this->item, '3');
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/alt-gorevler/'.$this->subTask->getId());

        self::assertSelectorTextContains('#malzemeler', 'DKP 2mm');
    }
}
