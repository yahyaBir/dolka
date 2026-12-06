<?php

namespace App\Tests\Functional\Stock;

use App\Entity\StockCount;
use App\Entity\User;
use App\Enum\CountStatus;
use App\Enum\Unit;
use App\Tests\Support\DatabaseTestCase;

final class StockCountScreenTest extends DatabaseTestCase
{
    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $category = $this->makeCategory(unit: Unit::Kilogram);
        $this->makeStockItem($category, 'DKP sac 2 mm', '10', $this->clerk, static fn ($i) => $i->setLocation('A-1'));
        $this->makeStockItem($category, 'DKP sac 3 mm', '4', $this->clerk);
    }

    private function latestCount(): ?StockCount
    {
        $this->em->clear();

        return $this->em->getRepository(StockCount::class)->findOneBy([]);
    }

    public function testWorkerHasNoAccess(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/stok/sayimlar');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/stok');
        self::assertSelectorNotExists('nav a[href="/stok/sayimlar"]');
    }

    public function testFullCountFlow(): void
    {
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/sayimlar');
        self::assertSelectorTextContains('main', 'Henüz sayım yapılmadı');

        $this->client->submitForm('Sayımı başlat', ['kategori' => '', 'note' => 'Yıl sonu']);
        $id = $this->latestCount()->getId();
        self::assertResponseRedirects('/stok/sayimlar/'.$id, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '(2 kart)');
        self::assertSelectorTextContains('[data-test="progress"]', '0 / 2');
        self::assertSelectorTextNotContains('[data-line="SAC-0001"]', 'Sistem:', 'Kör sayım: kaydetmeden sistem miktarı görünmez');

        // Hatalı değer: diğer satır kaydedilmez, girilenler korunur.
        $lines = $this->latestCount()->getLines();
        [$first, $second] = [$lines[0]->getId(), $lines[1]->getId()];
        $this->client->submitForm('Sayılanları kaydet', ["counted[$first]" => '9,5', "counted[$second]" => 'dört']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-line="SAC-0002"]', 'Geçerli bir miktar yazın.');
        self::assertInputValueSame("counted[$second]", 'dört');

        $this->client->submitForm('Sayılanları kaydet', ["counted[$first]" => '9,5', "counted[$second]" => '4']);
        self::assertResponseRedirects('/stok/sayimlar/'.$id, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="progress"]', '2 / 2');
        self::assertSelectorTextContains('[data-line="SAC-0001"]', 'Fark: -0,5 kg');
        self::assertSelectorTextContains('[data-line="SAC-0002"]', 'Fark yok');

        $this->client->submitForm('Sayımı onayla');
        self::assertResponseRedirects('/stok/sayimlar/'.$id, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '1 kartın miktarı düzeltildi');
        self::assertSelectorNotExists('input[name^="counted"]');
        self::assertSame(CountStatus::Completed, $this->latestCount()->getStatus());

        $this->client->request('GET', '/stok/SAC-0001');
        self::assertSelectorTextContains('[data-test="quantity"]', '9,5 kg');
        self::assertSelectorTextContains('table[data-test="movements"]', 'Sayım farkı');
    }

    public function testCancelLeavesStockUntouched(): void
    {
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/sayimlar');
        $this->client->submitForm('Sayımı başlat');
        $this->client->followRedirect();
        $id = $this->latestCount()->getId();
        $this->client->submitForm('Sayımı iptal et');

        self::assertResponseRedirects('/stok/sayimlar', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'iptal edildi');
        self::assertSame(CountStatus::Cancelled, $this->latestCount()->getStatus());

        $this->client->request('POST', '/stok/sayimlar/'.$id.'/onayla');
        self::assertResponseRedirects();
        self::assertSame(CountStatus::Cancelled, $this->latestCount()->getStatus(), 'CSRF olmadan ve kapalı sayımda işlem yok');
    }

    public function testExpiredSessionKeepsTypedCounts(): void
    {
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/sayimlar');
        $this->client->submitForm('Sayımı başlat');
        $this->client->followRedirect();
        $line = $this->latestCount()->getLines()[0]->getId();

        $this->client->submitForm('Sayılanları kaydet', ["counted[$line]" => '8', '_token' => 'eski']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="status"]', 'yazdıklarınız duruyor');
        self::assertInputValueSame("counted[$line]", '8');
        self::assertSame(0, $this->latestCount()->countedLines());
    }

    public function testMalformedInputIsIgnored(): void
    {
        $this->client->loginUser($this->clerk);
        $crawler = $this->client->request('GET', '/stok/sayimlar');
        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/stok/sayimlar', ['kategori' => '999', '_token' => $token]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Seçilen kategori bulunamadı');
        self::assertNull($this->latestCount(), 'Tüm depo sayımı sessizce açılmaz');

        $this->client->submitForm('Sayımı başlat');
        $crawler = $this->client->followRedirect();
        $count = $this->latestCount();
        $this->client->request('POST', '/stok/sayimlar/'.$count->getId(), [
            'counted' => [$count->getLines()[0]->getId() => ['x']],
            '_token' => $crawler->filter('#count-form input[name="_token"]')->attr('value'),
        ]);
        self::assertResponseRedirects('/stok/sayimlar/'.$count->getId(), 303);
        self::assertSame(0, $this->latestCount()->countedLines());
    }

    public function testUnknownCountIs404(): void
    {
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/sayimlar/999');
        self::assertResponseStatusCodeSame(404);
    }
}
