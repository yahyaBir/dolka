<?php

namespace App\Tests\Functional\Stock;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\StockItem;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Enum\Currency;
use App\Enum\Unit;
use App\Tests\Support\DatabaseTestCase;

/** Stok kartı listesi: erişim, fiyat gizliliği, arama ve filtreler (teknik özellikler dahil). */
final class StockItemListTest extends DatabaseTestCase
{
    private User $clerk;
    private Category $sac;
    private Category $mil;
    private Brand $festo;

    /** Örnek depo: 3 sac (biri kritik, biri tükenmiş), 2 mil/pnömatik (biri pasif). */
    private function seed(): void
    {
        $this->clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $this->sac = $this->makeCategory('Sac', 'SAC', [
            'Kalınlık' => [AttributeType::Number, 'mm'],
            'Kalite' => [AttributeType::Choice, null, ['DKP', 'Paslanmaz']],
            'Yüzey' => [AttributeType::Text],
        ], Unit::Kilogram);
        $this->mil = $this->makeCategory('Mil', 'MIL');
        $this->festo = new Brand('Festo');
        $smc = new Brand('SMC');
        $this->em->persist($this->festo);
        $this->em->persist($smc);
        $this->em->flush();

        $sac = fn (string $thickness, string $grade, ?string $surface = null) => function (StockItem $i) use ($thickness, $grade, $surface) {
            $i->setAttributeValue($this->attr('Kalınlık'), $thickness)
                ->setAttributeValue($this->attr('Kalite'), $grade)
                ->setAttributeValue($this->attr('Yüzey'), $surface);
        };

        $this->makeStockItem($this->sac, 'DKP sac 1 mm', '100', $this->clerk, function (StockItem $i) use ($sac) {
            $sac('1', 'DKP', 'Yağlı')($i);
            $i->setLocation('A-1')->setPrice('1250', Currency::Try, new \DateTimeImmutable('2026-01-15'));
        });
        $this->makeStockItem($this->sac, 'DKP sac 2,5 mm', '3', $this->clerk, function (StockItem $i) use ($sac) {
            $sac('2,5', 'DKP', 'Galvaniz kaplı')($i);
            $i->setCriticalLevel('5');
        });
        $this->makeStockItem($this->sac, 'Paslanmaz sac 3 mm', '0', $this->clerk, $sac('3', 'Paslanmaz'));
        $this->makeStockItem($this->mil, 'Pnömatik silindir', '4', $this->clerk, fn (StockItem $i) => $i->setBrand($this->festo)->setPartNumber('DSBC-32-100-PPVA'));
        $this->makeStockItem($this->mil, 'Eski valf', '1', $this->clerk, fn (StockItem $i) => $i->setBrand($smc)->setActive(false));
    }

    private function attr(string $name): CategoryAttribute
    {
        foreach ($this->sac->getAttributes() as $a) {
            if ($a->getName() === $name) {
                return $a;
            }
        }
        throw new \LogicException($name);
    }

    /** @param array<string, mixed> $query @return list<string> listedeki kodlar (masaüstü tablosu) */
    private function codes(array $query = []): array
    {
        $crawler = $this->client->request('GET', '/stok'.($query ? '?'.http_build_query($query) : ''));
        self::assertResponseIsSuccessful();

        return $crawler->filter('table.data-table tbody tr td:first-child')->each(static fn ($td) => trim($td->text()));
    }

    // --- Erişim ve fiyat gizliliği ---

    public function testAnonymousIsRedirectedToLogin(): void
    {
        foreach (['/stok', '/stok/SAC-0001', '/stok/yeni', '/stok/SAC-0001/duzenle'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/giris', message: $url);
        }
    }

    public function testWorkerSeesListAndDetailButNoPricesAndNoManagement(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/stok');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'DKP sac 1 mm');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('1.250,00', $html);
        self::assertStringNotContainsString('₺', $html);
        self::assertSelectorNotExists('table th:contains("Fiyat")');
        self::assertSelectorNotExists('a[href="/stok/yeni"]');

        $this->client->request('GET', '/stok/SAC-0001');
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('1.250,00', $html);
        self::assertStringNotContainsString('Son alış fiyatı', $html);
        self::assertSelectorNotExists('[data-test="price"]');
        self::assertSelectorNotExists('a[href="/stok/SAC-0001/duzenle"]');
    }

    public function testClerkSeesPrices(): void
    {
        $this->seed();
        $this->client->loginUser($this->clerk);

        $this->client->request('GET', '/stok');
        self::assertSelectorTextContains('table thead', 'Fiyat');
        self::assertSelectorTextContains('table tbody', '1.250,00 ₺');
        self::assertSelectorExists('a[href="/stok/yeni"]');

        $this->client->request('GET', '/stok/SAC-0001');
        self::assertSelectorTextContains('[data-test="price"]', 'Son alış fiyatı 1.250,00 ₺');
        self::assertSelectorTextContains('[data-test="price"]', '15.01.2026');
    }

    public function testAdminInheritsClerkRights(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('patron', User::ROLE_ADMIN));

        $this->client->request('GET', '/stok');
        self::assertSelectorTextContains('table tbody', '1.250,00 ₺');
        $this->client->request('GET', '/stok/yeni');
        self::assertResponseIsSuccessful();
    }

    // --- Liste içeriği ---

    public function testDefaultListShowsActiveCardsWithStateBadgesAndCount(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('usta'));

        self::assertSame(['MIL-0001', 'SAC-0001', 'SAC-0002', 'SAC-0003'], $this->codes());
        self::assertSelectorTextContains('[data-test="result-count"]', '4 stok kartı');
        self::assertSelectorTextContains('table tbody tr:nth-child(3)', 'Kritik');
        self::assertSelectorTextContains('table tbody tr:nth-child(3)', '3 kg');
        self::assertSelectorTextContains('table tbody tr:nth-child(4)', 'Tükendi');
        self::assertSelectorTextNotContains('table tbody tr:nth-child(2)', 'Kritik');
        self::assertSelectorTextContains('table tbody tr:nth-child(1)', 'DSBC-32-100-PPVA');
        self::assertSelectorTextContains('[data-test="critical-chip"]', 'Kritik stoklar (1)');
        // Mobil liste de aynı kartları gösterir
        self::assertSelectorCount(4, '[data-test="mobile-list"] > li');
    }

    public function testSearchMatchesCodeNamePartNumberAndBrand(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('usta'));

        self::assertSame(['SAC-0002'], $this->codes(['q' => 'sac-0002']));
        self::assertSame(['SAC-0003'], $this->codes(['q' => 'PASLANMAZ']));
        self::assertSame(['MIL-0001'], $this->codes(['q' => 'dsbc-32']));
        self::assertSame(['MIL-0001'], $this->codes(['q' => 'festo']));
    }

    public function testSearchHandlesTurkishCapitals(): void
    {
        $category = $this->makeCategory('Sensör', 'SNS');
        $this->makeStockItem($category, 'IŞIK SENSÖRÜ');
        $this->makeStockItem($category, 'Işık bariyeri');
        $this->makeStockItem($category, 'İndüktif sensör');
        $this->client->loginUser($this->makeUser('usta'));

        self::assertSame(['SNS-0001', 'SNS-0002'], $this->codes(['q' => 'ışık']));
        self::assertSame(['SNS-0001', 'SNS-0002'], $this->codes(['q' => 'IŞIK']));
        self::assertSame(['SNS-0001', 'SNS-0003'], $this->codes(['q' => 'sensör']));
        self::assertSame(['SNS-0003'], $this->codes(['q' => 'indüktif']));
    }

    public function testCategoryBrandCriticalAndStatusFilters(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('usta'));

        self::assertSame(['SAC-0001', 'SAC-0002', 'SAC-0003'], $this->codes(['kategori' => $this->sac->getId()]));
        self::assertSame(['MIL-0001'], $this->codes(['marka' => $this->festo->getId()]));
        self::assertSame(['SAC-0002'], $this->codes(['kritik' => '1']));
        self::assertSame(['MIL-0002'], $this->codes(['durum' => 'inactive']));
        self::assertSelectorTextContains('table tbody', 'Pasif');
        self::assertCount(5, $this->codes(['durum' => 'all']));
        self::assertCount(4, $this->codes(['durum' => 'bozuk', 'kategori' => 'abc', 'marka' => '-1']), 'Geçersiz değerler yok sayılır');
    }

    public function testCategoryFieldsBecomeFiltersAndColumns(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/stok');
        self::assertSelectorNotExists('[data-test="attribute-filters"]');
        self::assertSelectorTextNotContains('table thead', 'Kalınlık');

        $this->client->request('GET', '/stok?kategori='.$this->sac->getId());
        self::assertSelectorExists('[data-test="attribute-filters"]');
        self::assertSelectorExists(sprintf('input[name="ozellik[%d][min]"]', $this->attr('Kalınlık')->getId()));
        self::assertSelectorExists(sprintf('select[name="ozellik[%d]"] option[value="Paslanmaz"]', $this->attr('Kalite')->getId()));
        self::assertSelectorExists(sprintf('input[name="ozellik[%d]"]', $this->attr('Yüzey')->getId()));
        self::assertSelectorTextContains('table thead', 'Kalınlık');
        self::assertSelectorTextContains('table thead', 'Kalite');
        self::assertSelectorTextContains('table tbody tr:nth-child(2)', '2,5 mm');
        self::assertSelectorTextContains('table tbody tr:nth-child(2)', 'Galvaniz kaplı');
    }

    public function testNumberAttributeRangeAcceptsCommaDecimals(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('usta'));
        $id = $this->attr('Kalınlık')->getId();
        $base = ['kategori' => $this->sac->getId()];

        self::assertSame(['SAC-0002', 'SAC-0003'], $this->codes($base + ['ozellik' => [$id => ['min' => '2,5']]]));
        self::assertSame(['SAC-0001', 'SAC-0002'], $this->codes($base + ['ozellik' => [$id => ['max' => '2,5']]]));
        self::assertSame(['SAC-0002'], $this->codes($base + ['ozellik' => [$id => ['min' => '2', 'max' => '2,9']]]));
        // Girilen değerler formda kalır
        self::assertInputValueSame(sprintf('ozellik[%d][min]', $id), '2');
    }

    public function testChoiceAndTextAttributeFilters(): void
    {
        $this->seed();
        $this->client->loginUser($this->makeUser('usta'));
        $base = ['kategori' => $this->sac->getId()];

        self::assertSame(['SAC-0003'], $this->codes($base + ['ozellik' => [$this->attr('Kalite')->getId() => 'Paslanmaz']]));
        self::assertSame(['SAC-0002'], $this->codes($base + ['ozellik' => [$this->attr('Yüzey')->getId() => 'GALVANİZ']]));
        // Kategori seçilmeden özellik filtresi uygulanmaz
        self::assertCount(4, $this->codes(['ozellik' => [$this->attr('Kalite')->getId() => 'Paslanmaz']]));
    }

    public function testEmptyStates(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/stok');
        self::assertSelectorTextContains('main', 'Henüz stok kartı yok');
        self::assertSelectorTextContains('main', 'Depo sorumlusu stok kartı eklediğinde');

        $this->seed();
        $this->client->request('GET', '/stok?q=bulunmayan');
        self::assertSelectorTextContains('main', 'Filtreye uyan stok kartı yok');
        self::assertSelectorNotExists('table.data-table');
    }
}
