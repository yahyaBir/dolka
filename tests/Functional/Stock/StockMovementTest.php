<?php

namespace App\Tests\Functional\Stock;

use App\Entity\StockItem;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\MovementType;
use App\Enum\Unit;
use App\Tests\Support\DatabaseTestCase;

/** Depocunun elle girdiği giriş, çıkış ve düzeltme hareketleri. */
final class StockMovementTest extends DatabaseTestCase
{
    private User $clerk;
    private StockItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $this->item = $this->makeStockItem($this->makeCategory(unit: Unit::Kilogram), 'DKP sac 2 mm', '10', $this->clerk);
    }

    private function submit(string $kind, string $quantity, string $note = ''): void
    {
        $this->client->request('GET', '/stok/SAC-0001/hareket/'.$kind);
        self::assertResponseIsSuccessful();
        $this->client->submitForm(match ($kind) {
            'giris' => 'Girişi kaydet',
            'cikis' => 'Çıkışı kaydet',
            default => 'Düzeltmeyi kaydet',
        }, ['quantity' => $quantity, 'note' => $note]);
    }

    /** @return StockMovement[] en yeni önce */
    private function movements(): array
    {
        $this->em->clear();

        return $this->em->getRepository(StockMovement::class)->findBy([], ['id' => 'DESC']);
    }

    public function testResubmittedFormIsRecordedOnce(): void
    {
        $this->client->loginUser($this->clerk);
        $crawler = $this->client->request('GET', '/stok/SAC-0001/hareket/cikis');
        $form = $crawler->selectButton('Çıkışı kaydet')->form(['quantity' => '3']);

        $this->client->submit($form);
        self::assertResponseRedirects('/stok/SAC-0001', 303);
        $this->client->followRedirect();
        $this->client->submit($form); // çift dokunma: aynı form kimliği
        self::assertResponseRedirects('/stok/SAC-0001', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'zaten kaydedildi');

        self::assertCount(2, $this->movements(), 'Açılış + tek çıkış');
        self::assertSame('7.000', $this->reload($this->item)->getQuantity());
    }

    public function testFailedSubmissionCanBeCorrectedAndResent(): void
    {
        $this->client->loginUser($this->clerk);
        $crawler = $this->client->request('GET', '/stok/SAC-0001/hareket/cikis');
        $this->client->submit($crawler->selectButton('Çıkışı kaydet')->form(['quantity' => '50']));
        self::assertResponseStatusCodeSame(422);

        $this->client->submitForm('Çıkışı kaydet', ['quantity' => '4']);
        self::assertResponseRedirects('/stok/SAC-0001', 303);
        self::assertSame('6.000', $this->reload($this->item)->getQuantity());
    }

    public function testWorkerCannotRecordMovements(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/stok/SAC-0001');
        self::assertSelectorNotExists('[data-test="movement-actions"]');
        foreach (['giris', 'cikis', 'duzeltme'] as $kind) {
            $this->client->request('GET', '/stok/SAC-0001/hareket/'.$kind);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testInOutAndAdjustmentUpdateQuantityAndHistory(): void
    {
        $this->client->loginUser($this->clerk);

        $this->submit('giris', '1.250,5', 'İrsaliye 4471');
        self::assertResponseRedirects('/stok/SAC-0001', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Giriş kaydedildi: SAC-0001 → 1.260,5 kg.');

        $this->submit('cikis', '60,5', 'PRJ-2026-001 şasi');
        self::assertResponseRedirects('/stok/SAC-0001', 303);

        $this->submit('duzeltme', '1195', 'Sayımda 5 kg eksik çıktı');
        self::assertResponseRedirects('/stok/SAC-0001', 303);

        $this->client->request('GET', '/stok/SAC-0001');
        self::assertSelectorTextContains('[data-test="quantity"]', '1.195 kg');
        self::assertSelectorTextContains('table[data-test="movements"]', 'Sayımda 5 kg eksik çıktı');

        [$adjust, $out, $in] = $this->movements();
        self::assertSame([MovementType::Adjustment, '-5.000', 'Sayımda 5 kg eksik çıktı'], [$adjust->getType(), $adjust->getChange(), $adjust->getNote()]);
        self::assertSame([MovementType::Out, '-60.500'], [$out->getType(), $out->getChange()]);
        self::assertSame([MovementType::In, '1250.500', 'depocu'], [$in->getType(), $in->getChange(), $in->getUser()->getUsername()]);
    }

    public function testValidationErrors(): void
    {
        $this->client->loginUser($this->clerk);
        $cases = [
            ['cikis', '11', '', 'Stok yetersiz: mevcut 10 kg.'],
            ['giris', '0', '', 'Miktar sıfırdan büyük olmalı.'],
            ['giris', 'on', '', 'Geçerli bir miktar yazın'],
            ['duzeltme', '8', '', 'Düzeltmenin sebebini not olarak yazın.'],
            ['duzeltme', '10', 'kontrol', 'mevcut miktarla aynı'],
        ];
        foreach ($cases as [$kind, $quantity, $note, $message]) {
            $this->submit($kind, $quantity, $note);
            self::assertResponseStatusCodeSame(422, $kind.' '.$quantity);
            self::assertSelectorTextContains('[role="alert"]', $message);
            self::assertInputValueSame('quantity', $quantity, 'Girilen değer korunur');
        }
        self::assertCount(1, $this->movements(), 'Yalnızca açılış hareketi var');
        self::assertSame('10.000', $this->reload($this->item)->getQuantity());
    }

    public function testInvalidCsrfIsRejected(): void
    {
        $this->client->loginUser($this->clerk);
        $this->client->request('POST', '/stok/SAC-0001/hareket/giris', ['quantity' => '5', '_token' => 'yanlis']);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $this->movements());
    }

    public function testInactiveCardTakesNoMovements(): void
    {
        $this->item->setActive(false);
        $this->em->flush();
        $this->client->loginUser($this->clerk);

        $this->client->request('GET', '/stok/SAC-0001');
        self::assertSelectorNotExists('a[href="/stok/SAC-0001/hareket/giris"]');
        $this->submit('giris', '5');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Pasif karta hareket girilemez');
    }
}
