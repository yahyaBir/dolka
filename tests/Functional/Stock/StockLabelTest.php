<?php

namespace App\Tests\Functional\Stock;

use App\Entity\StockItem;
use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;

/** QR etiketleri: tek kart (kopya sayısıyla), listedeki süzgeçle toplu, yalnızca depo. */
final class StockLabelTest extends DatabaseTestCase
{
    private User $depo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->depo = $this->makeUser('depocu', User::ROLE_DEPO);
    }

    public function testSingleLabelCarriesTheCardAddressAsQr(): void
    {
        $item = $this->makeStockItem($this->makeCategory(), 'DKP sac 2mm', '5', $this->depo, static fn (StockItem $i) => $i->setLocation('Raf A3'));
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/'.$item->getCode());
        $this->client->clickLink('Etiket');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#labels .label');
        self::assertSelectorTextContains('#labels', 'SAC-0001');
        self::assertSelectorTextContains('#labels', 'Raf A3');
        self::assertSelectorExists('#labels .label__qr svg');
        self::assertSelectorNotExists('#sidebar', 'yazdırma sayfasında menü yok');

        $this->client->request('GET', '/stok/'.$item->getCode().'/etiket', ['adet' => 4]);
        self::assertSelectorCount(4, '#labels .label');
    }

    public function testQrEncodesTheAbsoluteCardUrl(): void
    {
        $svg = static::getContainer()->get(\App\Twig\QrExtension::class)->svg('http://localhost/stok/SAC-0001');
        self::assertStringStartsWith('<svg', $svg);
        self::assertStringContainsString('viewBox', $svg);
    }

    public function testBulkLabelsFollowTheListFilter(): void
    {
        $sheet = $this->makeCategory();
        $bolts = $this->makeCategory('Cıvata', 'CIV');
        $this->makeStockItem($sheet, 'Sac 1', '1', $this->depo);
        $this->makeStockItem($sheet, 'Sac 2', '1', $this->depo);
        $this->makeStockItem($bolts, 'M8', '1', $this->depo);
        $this->makeStockItem($sheet, 'Eski sac', '0', $this->depo, static fn (StockItem $i) => $i->setActive(false));
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok', ['kategori' => $sheet->getId()]);
        $link = $this->client->getCrawler()->selectLink('Etiket yazdır')->link();
        $this->client->click($link);

        $codes = $this->client->getCrawler()->filter('#labels .label')->each(static fn ($n) => $n->attr('data-code'));
        self::assertSame(['SAC-0001', 'SAC-0002'], $codes, 'süzgeç uygulanır, pasif kart basılmaz');
    }

    public function testWorkerCannotPrintLabels(): void
    {
        $item = $this->makeStockItem($this->makeCategory(), 'Sac', '1', $this->depo);
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/stok/'.$item->getCode().'/etiket');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/stok/etiketler');
        self::assertResponseStatusCodeSame(403);
    }
}
