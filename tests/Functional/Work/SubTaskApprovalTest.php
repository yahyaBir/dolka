<?php

namespace App\Tests\Functional\Work;

use App\Entity\StockItem;
use App\Entity\StockMovement;
use App\Entity\SubTask;
use App\Entity\TaskMaterial;
use App\Entity\User;
use App\Enum\MovementType;
use App\Enum\Unit;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Malzemeli alt görevin onay ekranı: gerçek miktarla düşüm, yetersiz stok, eski sayfa, çift onay, pano. */
final class SubTaskApprovalTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private SubTask $subTask;
    private StockItem $sheet;
    private TaskMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $task = $this->makeTask($this->makeProject($this->admin), 'Şasi imalatı');
        $this->subTask = $this->makeSubTask($task, $this->worker, 'Gövde kaynağı', WorkStatus::Review);
        $this->sheet = $this->makeStockItem($this->makeCategory('Sac', 'SAC', [], Unit::Kilogram), 'DKP 2mm', '20', $this->admin, static fn (StockItem $i) => $i->setUnit(Unit::Kilogram));
        $this->material = $this->makeMaterial($this->subTask, $this->sheet, '10');
    }

    private function url(): string
    {
        return '/alt-gorevler/'.$this->subTask->getId().'/onayla';
    }

    private function field(TaskMaterial $m): string
    {
        return 'used['.$m->getId().']';
    }

    private function consumptionCount(): int
    {
        return $this->em->getRepository(StockMovement::class)->count(['type' => MovementType::Consumption]);
    }

    public function testApproveWithoutMaterialsUnchanged(): void
    {
        $plain = $this->makeSubTask($this->subTask->getTask(), $this->worker, 'Boya', WorkStatus::Review);
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/alt-gorevler/'.$plain->getId());
        self::assertSelectorNotExists('a[href$="/onayla"]');
        $this->client->submitForm('Onayla');
        self::assertSame(WorkStatus::Done, $this->reload($plain)->getStatus());
    }

    public function testApproveScreenDeductsUsedQuantities(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/alt-gorevler/'.$this->subTask->getId());
        $this->client->click($crawler->filter('a[href$="/onayla"]')->link());
        self::assertResponseIsSuccessful();
        self::assertInputValueSame($this->field($this->material), '10');

        $this->client->submitForm('Onayla ve stoktan düş', [$this->field($this->material) => '12,5']);
        self::assertResponseRedirects('/gorevler/'.$this->subTask->getTask()->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'malzemeler stoktan düşüldü');

        self::assertSame(WorkStatus::Done, $this->reload($this->subTask)->getStatus());
        self::assertSame(WorkStatus::Done, $this->reload($this->subTask->getTask())->getStatus());
        self::assertSame('7.500', $this->reload($this->sheet)->getQuantity());
        self::assertSame('12.500', $this->reload($this->material)->getUsedQuantity());
    }

    public function testShortageBlocksApprovalAndChangesNothing(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', $this->url());
        $this->client->submitForm('Onayla ve stoktan düş', [$this->field($this->material) => '25']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Stok yetersiz');
        self::assertSelectorTextContains('main', 'gereken 25 kg, mevcut 20 kg');
        self::assertSame(WorkStatus::Review, $this->reload($this->subTask)->getStatus());
        self::assertSame('20.000', $this->reload($this->sheet)->getQuantity());
        self::assertSame(0, $this->consumptionCount());
        self::assertFalse($this->reload($this->material)->isConsumed());
    }

    public function testUsedQuantityParsingRules(): void
    {
        $bolt = $this->makeStockItem($this->makeCategory('Bağlantı', 'BAG'), 'M8 civata', '100', $this->admin);
        $boltMaterial = $this->makeMaterial($this->subTask, $bolt, '8');
        $this->client->loginUser($this->admin);

        foreach (['2,5' => 'küsuratlı olamaz', '-1' => 'negatif olamaz', 'abc' => 'Geçerli bir miktar'] as $input => $message) {
            $this->client->request('GET', $this->url());
            $this->client->submitForm('Onayla ve stoktan düş', [$this->field($this->material) => '10', $this->field($boltMaterial) => $input]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('main', $message);
        }

        self::assertSame(WorkStatus::Review, $this->reload($this->subTask)->getStatus());
        self::assertSame(0, $this->consumptionCount());
    }

    public function testListChangedSinceThePageWasOpenedIsRejected(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->url());
        $form = $crawler->selectButton('Onayla ve stoktan düş')->form();

        $this->makeMaterial($this->reload($this->subTask), $this->makeStockItem($this->makeCategory('Mil', 'MIL'), 'Ø20 mil', '5', $this->makeUser('depo', User::ROLE_DEPO)), '1');

        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Malzeme listesi değişti. Sayfayı yenileyip tekrar deneyin.');
        self::assertSame(WorkStatus::Review, $this->reload($this->subTask)->getStatus());
        self::assertSame(0, $this->consumptionCount());
    }

    public function testCardSwappedSinceThePageWasOpenedIsRejected(): void
    {
        $bolt = $this->makeStockItem($this->makeCategory('Bağlantı', 'BAG', [], Unit::Kilogram), 'M8 civata', '50', $this->admin, static fn (StockItem $i) => $i->setUnit(Unit::Kilogram));
        $this->client->loginUser($this->admin);
        $form = $this->client->request('GET', $this->url())->selectButton('Onayla ve stoktan düş')->form();

        // Depocu bu arada malzemenin kartını değiştirir.
        $material = $this->reload($this->material);
        $material->setItem($this->em->find(StockItem::class, $bolt->getId()));
        $this->em->flush();

        $this->client->submit($form, [$this->field($this->material) => '12,5']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Malzeme listesi değişti. Sayfayı yenileyip tekrar deneyin.');
        self::assertSame(WorkStatus::Review, $this->reload($this->subTask)->getStatus());
        self::assertSame('50.000', $this->reload($bolt)->getQuantity());
        self::assertSame(0, $this->consumptionCount());
    }

    public function testDoubleApprovalDeductsOnce(): void
    {
        $this->client->loginUser($this->admin);
        $form1 = $this->client->request('GET', $this->url())->selectButton('Onayla ve stoktan düş')->form();
        $form2 = $this->client->request('GET', $this->url())->selectButton('Onayla ve stoktan düş')->form();

        $this->client->submit($form1);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        $this->client->submit($form2);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'şu anda yapılamaz');

        self::assertSame(1, $this->consumptionCount());
        self::assertSame('10.000', $this->reload($this->sheet)->getQuantity());
    }

    public function testGenericApproveRouteRefusesSubTasksWithMaterials(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/pano');
        $token = $crawler->filter('[data-card][data-id="'.$this->subTask->getId().'"]')->attr('data-token');

        $this->client->request('POST', '/alt-gorevler/'.$this->subTask->getId().'/islem/approve', ['_token' => $token]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'onay ekranından kullanılan miktarları girerek onaylayın');
        self::assertSame(WorkStatus::Review, $this->reload($this->subTask)->getStatus());
        self::assertSame(0, $this->consumptionCount());
    }

    public function testWorkerCannotOpenApproveScreen(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', $this->url());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $this->url());
        self::assertResponseStatusCodeSame(403);
    }

    private function approveWith(string $used): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', $this->url());
        $this->client->submitForm('Onayla ve stoktan düş', [$this->field($this->material) => $used]);
        self::assertResponseRedirects();
    }

    private function reopen(): void
    {
        $crawler = $this->client->request('GET', '/alt-gorevler/'.$this->subTask->getId());
        $form = $crawler->filter('form[action$="/islem/reopen"]')->form(['note' => 'Ölçü hatalı, tekrar kaynak']);
        $this->client->submit($form);
        $this->client->followRedirect();
    }

    public function testReopenReturnsConsumedStock(): void
    {
        $this->approveWith('12,5');
        self::assertSame('7.500', $this->reload($this->sheet)->getQuantity());

        $this->reopen();

        self::assertSame(WorkStatus::InProgress, $this->reload($this->subTask)->getStatus());
        self::assertSame('20.000', $this->reload($this->sheet)->getQuantity());
        $material = $this->reload($this->material);
        self::assertFalse($material->isConsumed());
        self::assertTrue($material->isEditable());
        $returns = $this->em->getRepository(StockMovement::class)->findBy(['type' => MovementType::Return]);
        self::assertCount(1, $returns);
        self::assertSame('12.500', $returns[0]->getChange());
        self::assertSame($this->subTask->getId(), $returns[0]->getSubTask()?->getId());
    }

    public function testReopenAfterZeroUsageWritesNoMovement(): void
    {
        $this->approveWith('0');
        $before = $this->em->getRepository(StockMovement::class)->count([]);

        $this->reopen();

        self::assertSame(WorkStatus::InProgress, $this->reload($this->subTask)->getStatus());
        self::assertSame($before, $this->em->getRepository(StockMovement::class)->count([]));
        self::assertFalse($this->reload($this->material)->isConsumed());
    }

    public function testMovementHistoryLinksToSubTask(): void
    {
        $this->approveWith('4');
        $this->client->request('GET', '/stok/'.$this->sheet->getCode());

        self::assertSelectorExists('[data-test="movements"] a[href="/alt-gorevler/'.$this->subTask->getId().'"]');
    }

    public function testBoardCardPointsDoneColumnToApproveScreen(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/pano');
        $targets = json_decode((string) $crawler->filter('[data-card][data-id="'.$this->subTask->getId().'"]')->attr('data-targets'), true, flags: JSON_THROW_ON_ERROR);

        self::assertStringEndsWith('/alt-gorevler/'.$this->subTask->getId().'/onayla', $targets['done']['url']);
        self::assertTrue($targets['done']['screen']);
        self::assertFalse($targets['in_progress']['screen'] ?? false);
    }
}
