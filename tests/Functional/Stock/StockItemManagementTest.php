<?php

namespace App\Tests\Functional\Stock;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\StockItem;
use App\Entity\StockMovement;
use App\Entity\Supplier;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Enum\Currency;
use App\Enum\MovementType;
use App\Enum\Unit;
use App\Tests\Support\DatabaseTestCase;

/** Stok kartı ekleme (kategori adımı, açılış miktarı), düzenleme ve detay sayfası. */
final class StockItemManagementTest extends DatabaseTestCase
{
    private User $clerk;
    private Category $sac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clerk = $this->makeUser('depocu', User::ROLE_DEPO);
        $this->sac = $this->makeCategory('Sac', 'SAC', [
            'Kalınlık' => [AttributeType::Number, 'mm', [], true],
            'Kalite' => [AttributeType::Choice, null, ['DKP', 'Paslanmaz'], true],
            'Yüzey' => [AttributeType::Text],
        ], Unit::Kilogram);
    }

    private function attr(string $name, ?Category $category = null): CategoryAttribute
    {
        foreach (($category ?? $this->sac)->getAttributes() as $a) {
            if ($a->getName() === $name) {
                return $a;
            }
        }
        throw new \LogicException($name);
    }

    private function field(string $attrName): string
    {
        return sprintf('stock_item[attr_%d]', $this->attr($attrName)->getId());
    }

    private function item(string $code): ?StockItem
    {
        $this->em->clear();

        return $this->em->getRepository(StockItem::class)->findOneBy(['code' => $code]);
    }

    /** @param array<string, string> $values */
    private function createSac(array $values = []): void
    {
        $this->client->request('GET', '/stok/yeni?kategori='.$this->sac->getId());
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Stok kartını oluştur', $values + [
            'stock_item[name]' => 'DKP sac 2 mm',
            'stock_item[openingQuantity]' => '12,5',
            $this->field('Kalınlık') => '2',
            $this->field('Kalite') => 'DKP',
        ]);
    }

    // --- Yetki ---

    public function testWorkerCannotCreateOrEdit(): void
    {
        $item = $this->makeStockItem($this->sac, 'DKP', '1', $this->clerk, fn (StockItem $i) => $i
            ->setAttributeValue($this->attr('Kalınlık'), '2')->setAttributeValue($this->attr('Kalite'), 'DKP'));
        $this->client->loginUser($this->makeUser('usta'));

        foreach (['/stok/yeni', '/stok/yeni?kategori='.$this->sac->getId(), '/stok/'.$item->getCode().'/duzenle'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
        $this->client->request('POST', '/stok/yeni?kategori='.$this->sac->getId(), ['stock_item' => ['name' => 'X']]);
        self::assertResponseStatusCodeSame(403);
    }

    // --- 1. adım: kategori seçimi ---

    public function testNewStartsWithActiveCategoryChoices(): void
    {
        $this->makeCategory('Eski', 'ESK')->setActive(false);
        $this->em->flush();
        $this->client->loginUser($this->clerk);

        $this->client->request('GET', '/stok/yeni');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists(sprintf('[data-test="category-choices"] a[href="/stok/yeni?kategori=%d"]', $this->sac->getId()));
        self::assertSelectorTextContains('[data-test="category-choices"]', 'Kalınlık, Kalite, Yüzey');
        self::assertSelectorTextNotContains('[data-test="category-choices"]', 'Eski');
        self::assertSelectorNotExists('form[name="stock_item"]');

        // Pasif veya olmayan kategoriyle form açılmaz, seçim ekranı gelir
        $inactive = $this->em->getRepository(Category::class)->findOneBy(['prefix' => 'ESK']);
        foreach (['?kategori='.$inactive->getId(), '?kategori=999', '?kategori=abc'] as $query) {
            $this->client->request('GET', '/stok/yeni'.$query);
            self::assertSelectorExists('[data-test="category-choices"]', $query);
        }
    }

    public function testWithoutCategoriesExplainsWhatToDo(): void
    {
        $this->sac->setActive(false);
        $this->em->flush();
        $this->client->loginUser($this->clerk);

        $this->client->request('GET', '/stok/yeni');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Önce bir kategori gerekli');
        self::assertSelectorExists('main a[href="/stok/kategoriler/yeni"]');
    }

    // --- 2. adım: kart formu ---

    public function testFormHasCategoryFieldsAndDefaultUnit(): void
    {
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/yeni?kategori='.$this->sac->getId());

        self::assertSelectorTextContains('[data-test="category"]', 'Sac');
        self::assertSelectorExists('input[name="'.$this->field('Kalınlık').'"][inputmode="decimal"]');
        self::assertSelectorExists('select[name="'.$this->field('Kalite').'"] option[value="Paslanmaz"]');
        self::assertSelectorExists('input[name="'.$this->field('Yüzey').'"]');
        self::assertSelectorExists('select[name="stock_item[unit]"] option[value="kg"][selected]');
        self::assertSelectorExists('input[name="stock_item[openingQuantity]"][inputmode="decimal"]');
        self::assertSelectorExists('input[name="stock_item[unitPrice]"]');
        self::assertSelectorNotExists('select[name="stock_item[category]"]');
        self::assertSelectorNotExists('input[name="stock_item[active]"]');
    }

    public function testCreateAssignsCodeAndRecordsOpeningMovement(): void
    {
        $festo = new Brand('Festo');
        $supplier = (new Supplier('Demir Ticaret'))->setPhone('0532 111 22 33');
        $this->em->persist($festo);
        $this->em->persist($supplier);
        $this->em->flush();
        $this->client->loginUser($this->clerk);

        $this->createSac([
            $this->field('Kalınlık') => '2,0',
            $this->field('Yüzey') => 'Yağlı',
            'stock_item[criticalLevel]' => '2,5',
            'stock_item[brand]' => (string) $festo->getId(),
            'stock_item[supplier]' => (string) $supplier->getId(),
            'stock_item[partNumber]' => 'DKP-2',
            'stock_item[location]' => 'A-3',
            'stock_item[unitPrice]' => '1.250,5',
            'stock_item[currency]' => 'EUR',
        ]);

        self::assertResponseRedirects('/stok/SAC-0001', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"DKP sac 2 mm" eklendi (SAC-0001).');
        self::assertSelectorTextContains('[data-test="quantity"]', '12,5 kg');
        self::assertSelectorTextContains('table[data-test="movements"] tbody tr', 'Açılış');
        self::assertSelectorTextContains('table[data-test="movements"] tbody tr', '+12,5 kg');
        self::assertSelectorTextContains('table[data-test="movements"] tbody tr', 'Depocu Test');

        $item = $this->item('SAC-0001');
        self::assertSame('12.500', $item->getQuantity());
        self::assertSame('2.500', $item->getCriticalLevel());
        self::assertSame(Unit::Kilogram, $item->getUnit());
        self::assertSame('2.000', $item->getAttributeValue($this->attr('Kalınlık', $item->getCategory())));
        self::assertSame('DKP', $item->getAttributeValue($this->attr('Kalite', $item->getCategory())));
        self::assertSame('Yağlı', $item->getAttributeValue($this->attr('Yüzey', $item->getCategory())));
        self::assertSame(['Festo', 'Demir Ticaret', 'DKP-2', 'A-3'], [$item->getBrand()->getName(), $item->getSupplier()->getName(), $item->getPartNumber(), $item->getLocation()]);
        self::assertSame(['1250.50', Currency::Eur], [$item->getUnitPrice(), $item->getCurrency()]);
        self::assertNotNull($item->getPriceUpdatedAt());
        self::assertSame('depocu', $item->getCreatedBy()->getUsername());

        $movements = $this->em->getRepository(StockMovement::class)->findAll();
        self::assertCount(1, $movements);
        self::assertSame(MovementType::Opening, $movements[0]->getType());
        self::assertSame('12.500', $movements[0]->getChange());
    }

    public function testEmptyOpeningQuantityMeansZero(): void
    {
        $this->client->loginUser($this->clerk);
        $this->createSac(['stock_item[openingQuantity]' => '']);

        self::assertResponseRedirects('/stok/SAC-0001');
        self::assertSame('0.000', $this->item('SAC-0001')->getQuantity());
    }

    public function testRequiredAttributesAreReportedOnTheirFields(): void
    {
        $this->client->loginUser($this->clerk);
        $this->createSac([$this->field('Kalınlık') => '', $this->field('Kalite') => '']);

        self::assertResponseStatusCodeSame(422);
        $crawler = $this->client->getCrawler();
        $errorOf = fn (string $attr) => $crawler->filter('input[name="'.$this->field($attr).'"], select[name="'.$this->field($attr).'"]')
            ->closest('.field')->filter('.field__errors')->text('');
        self::assertSame('Kalınlık boş olamaz.', $errorOf('Kalınlık'));
        self::assertSame('Kalite boş olamaz.', $errorOf('Kalite'));
        self::assertSelectorNotExists('.form-alert');
        self::assertNull($this->item('SAC-0001'));
    }

    public function testFractionalOpeningQuantityIsRejectedForPieces(): void
    {
        $mil = $this->makeCategory('Mil', 'MIL');
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/yeni?kategori='.$mil->getId());
        $this->client->submitForm('Stok kartını oluştur', [
            'stock_item[name]' => 'Ø20 mil',
            'stock_item[openingQuantity]' => '2,5',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--error', 'Adet cinsinden miktar küsuratlı olamaz.');
        self::assertInputValueSame('stock_item[openingQuantity]', '2,5');
        self::assertSame(0, $this->em->getRepository(StockItem::class)->count([]));
        self::assertSame(0, $this->em->getRepository(StockMovement::class)->count([]));
    }

    public function testInvalidOpeningQuantityShowsServiceMessage(): void
    {
        $this->client->loginUser($this->clerk);
        $this->createSac(['stock_item[openingQuantity]' => '-3']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--error', 'Miktar negatif olamaz.');

        $this->createSac(['stock_item[openingQuantity]' => 'on iki']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field--error', 'Geçerli bir miktar yazın');
        self::assertSame(0, $this->em->getRepository(StockItem::class)->count([]));
    }

    public function testInvalidNumbersInNumericFields(): void
    {
        $this->client->loginUser($this->clerk);
        $this->createSac([
            $this->field('Kalınlık') => 'iki',
            'stock_item[criticalLevel]' => '5 kg',
            'stock_item[unitPrice]' => 'pahalı',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorCount(3, '.field--error');
        foreach ([$this->field('Kalınlık'), 'stock_item[criticalLevel]', 'stock_item[unitPrice]'] as $name) {
            self::assertSame(
                'Geçerli bir sayı yazın.',
                $this->client->getCrawler()->filter('input[name="'.$name.'"]')->closest('.field')->filter('.field__errors')->text(),
                $name,
            );
        }
        self::assertInputValueSame($this->field('Kalınlık'), 'iki');
    }

    public function testNegativeCriticalLevelAndPriceAreRejected(): void
    {
        $this->client->loginUser($this->clerk);
        $this->createSac(['stock_item[criticalLevel]' => '-1', 'stock_item[unitPrice]' => '-5']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Kritik seviye negatif olamaz.');
        self::assertSelectorTextContains('main', 'Fiyat negatif olamaz.');
    }

    // --- Düzenleme ---

    private function existing(): StockItem
    {
        return $this->makeStockItem($this->sac, 'DKP sac 2 mm', '12,5', $this->clerk, fn (StockItem $i) => $i
            ->setAttributeValue($this->attr('Kalınlık'), '2')
            ->setAttributeValue($this->attr('Kalite'), 'DKP')
            ->setPrice('100', Currency::Try, new \DateTimeImmutable('2020-01-01')));
    }

    public function testEditShowsQuantityReadOnlyAndCurrentValues(): void
    {
        $this->existing();
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/SAC-0001/duzenle');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="quantity-readonly"]', '12,5 kg');
        self::assertSelectorNotExists('input[name="stock_item[openingQuantity]"]');
        self::assertSelectorNotExists('[name="stock_item[quantity]"]');
        self::assertSelectorNotExists('[name="stock_item[category]"]');
        self::assertInputValueSame($this->field('Kalınlık'), '2');
        self::assertSelectorExists('select[name="'.$this->field('Kalite').'"] option[value="DKP"][selected]');
        self::assertInputValueSame('stock_item[unitPrice]', '100');
        self::assertCheckboxChecked('stock_item[active]');
    }

    public function testEditUpdatesFieldsAndPriceDate(): void
    {
        $this->existing();
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/SAC-0001/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', [
            'stock_item[name]' => 'DKP sac 2 mm (1000x2000)',
            $this->field('Kalınlık') => '2,5',
            'stock_item[unitPrice]' => '120,75',
            'stock_item[criticalLevel]' => '3',
        ]);

        self::assertResponseRedirects('/stok/SAC-0001', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"DKP sac 2 mm (1000x2000)" güncellendi (SAC-0001).');

        $item = $this->item('SAC-0001');
        self::assertSame('DKP sac 2 mm (1000x2000)', $item->getName());
        self::assertSame('2.500', $item->getAttributeValue($this->attr('Kalınlık', $item->getCategory())));
        self::assertSame('120.75', $item->getUnitPrice());
        self::assertGreaterThan(new \DateTimeImmutable('2025-01-01'), $item->getPriceUpdatedAt());
        self::assertSame('12.500', $item->getQuantity());
    }

    public function testEditWithoutPriceChangeKeepsPriceDate(): void
    {
        $this->existing();
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/SAC-0001/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['stock_item[location]' => 'B-2']);

        self::assertResponseRedirects();
        $item = $this->item('SAC-0001');
        self::assertSame('B-2', $item->getLocation());
        self::assertEquals(new \DateTimeImmutable('2020-01-01'), $item->getPriceUpdatedAt());
    }

    public function testQuantityAndCategoryCannotBeChangedByPostingThem(): void
    {
        $this->existing();
        $mil = $this->makeCategory('Mil', 'MIL');
        $this->client->loginUser($this->clerk);
        $crawler = $this->client->request('GET', '/stok/SAC-0001/duzenle');
        $values = $crawler->selectButton('Değişiklikleri kaydet')->form()->getPhpValues();
        $values['stock_item']['quantity'] = '999';
        $values['stock_item']['category'] = (string) $mil->getId();
        $values['stock_item']['code'] = 'MIL-0001';
        $this->client->request('POST', '/stok/SAC-0001/duzenle', $values);

        self::assertResponseStatusCodeSame(422);
        $item = $this->item('SAC-0001');
        self::assertSame('12.500', $item->getQuantity());
        self::assertSame('Sac', $item->getCategory()->getName());
        self::assertCount(1, $this->em->getRepository(StockMovement::class)->findAll());
    }

    public function testCardCanBeDeactivated(): void
    {
        $this->existing();
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/SAC-0001/duzenle');
        $form = $this->client->getCrawler()->selectButton('Değişiklikleri kaydet')->form();
        $form['stock_item[active]']->untick();
        $this->client->submit($form);

        self::assertResponseRedirects();
        self::assertFalse($this->item('SAC-0001')->isActive());
    }

    public function testUnitIsLockedWhenCardHasStock(): void
    {
        $this->existing();
        $this->client->loginUser($this->clerk);
        $crawler = $this->client->request('GET', '/stok/SAC-0001/duzenle');
        self::assertSelectorExists('select[name="stock_item[unit]"][disabled]');
        self::assertSelectorTextContains('main', 'birim değiştirilemez');

        // Devre dışı alan elle gönderilse de yok sayılır.
        $values = $crawler->selectButton('Değişiklikleri kaydet')->form()->getPhpValues();
        $values['stock_item']['unit'] = 'm';
        $this->client->request('POST', '/stok/SAC-0001/duzenle', $values);
        self::assertResponseRedirects('/stok/SAC-0001', 303);
        self::assertSame(Unit::Kilogram, $this->item('SAC-0001')->getUnit());
    }

    public function testUnitCanChangeWhileCardIsEmpty(): void
    {
        $this->makeStockItem($this->sac, 'DKP sac 3 mm', '0', $this->clerk, fn (StockItem $i) => $i
            ->setAttributeValue($this->attr('Kalınlık'), '3')
            ->setAttributeValue($this->attr('Kalite'), 'DKP'));
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/SAC-0001/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['stock_item[unit]' => 'adet']);

        self::assertResponseRedirects('/stok/SAC-0001', 303);
        self::assertSame(Unit::Piece, $this->item('SAC-0001')->getUnit());
    }

    public function testThousandsSeparatorAndTooManyDecimals(): void
    {
        $this->client->loginUser($this->clerk);
        $this->createSac(['stock_item[openingQuantity]' => '1.500', 'stock_item[criticalLevel]' => '1.000', 'stock_item[unitPrice]' => '1.250,50']);
        self::assertResponseRedirects('/stok/SAC-0001', 303);
        $item = $this->item('SAC-0001');
        self::assertSame('1500.000', $item->getQuantity(), '"1.500" Türkçede bin beş yüzdür');
        self::assertSame('1000.000', $item->getCriticalLevel());
        self::assertSame('1250.50', $item->getUnitPrice());

        $this->createSac(['stock_item[name]' => 'Fiyatı hatalı', 'stock_item[unitPrice]' => '12,999']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Geçerli bir sayı yazın.');

        $this->createSac(['stock_item[name]' => 'Miktarı hatalı', 'stock_item[openingQuantity]' => '0,0004']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'en fazla 3 ondalık');
    }

    public function testTooLargeCriticalLevelAndPriceAreRejected(): void
    {
        $this->client->loginUser($this->clerk);
        $this->createSac(['stock_item[criticalLevel]' => '999999999999999', 'stock_item[unitPrice]' => '99999999999']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Kritik seviye çok büyük.');
        self::assertSelectorTextContains('main', 'Fiyat çok büyük.');
    }

    public function testRemovedChoiceValueIsKeptOnEdit(): void
    {
        $item = $this->existing();
        $this->attr('Kalite')->setChoices(['Paslanmaz', 'Galvaniz']);
        $this->em->flush();
        $this->client->loginUser($this->clerk);
        $this->client->request('GET', '/stok/SAC-0001/duzenle');
        self::assertSelectorExists('select[name="'.$this->field('Kalite').'"] option[value="DKP"][selected]');

        $this->client->submitForm('Değişiklikleri kaydet');
        self::assertResponseRedirects();
        self::assertSame('DKP', $this->item($item->getCode())->getAttributeValue($this->attr('Kalite', $this->item($item->getCode())->getCategory())));
    }

    // --- Detay ---

    public function testShowPageContent(): void
    {
        $supplier = (new Supplier('Demir Ticaret'))->setPhone('0532 111 22 33')->setEmail('satis@demir.test');
        $brand = new Brand('Borçelik');
        $this->em->persist($supplier);
        $this->em->persist($brand);
        $this->em->flush();
        $this->makeStockItem($this->sac, 'DKP sac 2 mm', '3', $this->clerk, fn (StockItem $i) => $i
            ->setAttributeValue($this->attr('Kalınlık'), '2')
            ->setAttributeValue($this->attr('Kalite'), 'DKP')
            ->setCriticalLevel('5')
            ->setSupplier($supplier)
            ->setBrand($brand)
            ->setPartNumber('BRC-2000')
            ->setLocation('Raf A-3')
            ->setDescription('1000x2000 levha'));
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/stok/SAC-0001');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'DKP sac 2 mm');
        self::assertSelectorTextContains('[data-test="code"]', 'SAC-0001');
        self::assertSelectorTextContains('main', 'Aktif');
        self::assertSelectorTextContains('[data-test="quantity"]', '3 kg');
        self::assertSelectorTextContains('[data-test="quantity"]', 'Kritik');
        self::assertSelectorTextContains('[data-test="quantity"]', 'Kritik seviye: 5 kg');
        self::assertSelectorTextContains('main', '2 mm');
        self::assertSelectorTextContains('main', 'Yüzey');
        self::assertSelectorTextContains('main', 'Borçelik');
        self::assertSelectorTextContains('main', 'BRC-2000');
        self::assertSelectorTextContains('main', 'Raf A-3');
        self::assertSelectorTextContains('main', '1000x2000 levha');
        self::assertSelectorExists('[data-test="supplier"] a[href="tel:05321112233"]');
        self::assertSelectorExists('[data-test="supplier"] a[href="mailto:satis@demir.test"]');
        self::assertSelectorTextContains('table[data-test="movements"]', 'Açılış');
        self::assertSelectorTextContains('table[data-test="movements"]', '+3 kg');
    }

    public function testShowOutOfStockAndUnknownCode(): void
    {
        $this->makeStockItem($this->sac, 'Boş', '0', $this->clerk, fn (StockItem $i) => $i
            ->setAttributeValue($this->attr('Kalınlık'), '2')->setAttributeValue($this->attr('Kalite'), 'DKP'));
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/stok/SAC-0001');
        self::assertSelectorTextContains('[data-test="quantity"]', 'Tükendi');
        self::assertSelectorTextContains('[data-test="quantity"]', 'Kritik seviye tanımlı değil');

        $this->client->request('GET', '/stok/SAC-9999');
        self::assertResponseStatusCodeSame(404);
    }
}
