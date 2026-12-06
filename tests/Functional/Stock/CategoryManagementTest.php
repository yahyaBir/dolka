<?php

namespace App\Tests\Functional\Stock;

use App\Entity\Category;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Enum\Unit;
use App\Tests\Support\DatabaseTestCase;

/** Stok kategorileri ve teknik alanları yönetimi (/stok/kategoriler). */
final class CategoryManagementTest extends DatabaseTestCase
{
    private User $depo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->depo = $this->makeUser('depocu', User::ROLE_DEPO);
    }

    private function findByName(string $name): ?Category
    {
        $this->em->clear();

        return $this->em->getRepository(Category::class)->findOneBy(['name' => $name]);
    }

    /**
     * Formu sayfadan okuyup (CSRF vb. dahil) değerleri birleştirerek gönderir.
     * Teknik alanlar koleksiyonu prototipten JS ile eklendiği için ham POST ile verilir.
     *
     * @param array<string, mixed>                    $fields     category[...] alanları
     * @param array<int|string, array<string, mixed>>|null $attributes null ise sayfadaki satırlar korunur
     */
    private function submitCategory(string $url, string $button, array $fields, ?array $attributes = null): void
    {
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton($button)->form();
        $values = $form->getPhpValues();
        $values['category'] = array_replace($values['category'], $fields);
        if (null !== $attributes) {
            $values['category']['attributes'] = $attributes;
        }
        $this->client->request('POST', $form->getUri(), $values);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        foreach (['/stok/kategoriler', '/stok/kategoriler/yeni'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/giris');
        }
    }

    public function testWorkerIsForbidden(): void
    {
        $category = $this->makeCategory();
        $this->client->loginUser($this->makeUser('usta'));

        foreach (['/stok/kategoriler', '/stok/kategoriler/yeni', '/stok/kategoriler/'.$category->getId().'/duzenle'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
        $this->client->request('POST', '/stok/kategoriler/yeni', ['category' => ['name' => 'Sızma', 'prefix' => 'SZM']]);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->findByName('Sızma'));
    }

    public function testDepoAndAdminCanOpen(): void
    {
        foreach ([$this->depo, $this->makeUser('patron', User::ROLE_ADMIN)] as $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', '/stok/kategoriler');
            self::assertResponseIsSuccessful();
            $this->client->request('GET', '/stok/kategoriler/yeni');
            self::assertResponseIsSuccessful();
        }
    }

    public function testEmptyStateHasCallToAction(): void
    {
        $this->client->loginUser($this->depo);
        $this->client->request('GET', '/stok/kategoriler');
        self::assertSelectorTextContains('main', 'Henüz kategori yok');
        self::assertSelectorExists('main a[href="/stok/kategoriler/yeni"]');
    }

    public function testListShowsPrefixUnitFieldCountAndActiveCardCount(): void
    {
        $sac = $this->makeCategory('Sac', 'SAC', [
            'Kalınlık' => [AttributeType::Number, 'mm'],
            'Kalite' => [AttributeType::Choice, null, ['DKP', 'Paslanmaz 304']],
        ], Unit::Kilogram);
        $this->makeStockItem($sac, 'DKP sac 2mm');
        $this->makeStockItem($sac, 'DKP sac 3mm');
        $passive = $this->makeStockItem($sac, 'Eski sac');
        $passive->setActive(false);
        $this->em->flush();
        $this->makeCategory('Pnömatik', 'PNO')->setActive(false);
        $this->em->flush();

        $this->client->loginUser($this->depo);
        $crawler = $this->client->request('GET', '/stok/kategoriler');
        self::assertResponseIsSuccessful();

        $rows = $crawler->filter('#categories tbody tr')->each(static fn ($tr) => $tr->filter('td')->each(static fn ($td) => trim(preg_replace('/\s+/', ' ', $td->text()))));
        self::assertSame(['Sac', 'SAC-…', 'Kilogram', '2', '2', 'Aktif'], array_slice($rows[0], 0, 6), 'Pasif kart sayılmaz');
        self::assertSame(['Pnömatik', 'PNO-…', 'Adet', '0', '0', 'Pasif'], array_slice($rows[1], 0, 6), 'Pasifler sonda');
    }

    public function testCreateWithAttributesViaCollection(): void
    {
        $this->client->loginUser($this->depo);
        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', [
            'name' => '  Sac  ',
            'prefix' => 'sac',
            'defaultUnit' => 'kg',
            'description' => 'Levha malzemeler',
        ], [
            0 => ['name' => 'Kalınlık', 'type' => 'number', 'unit' => 'mm', 'choicesText' => '', 'required' => '1', 'position' => '1'],
            1 => ['name' => 'Kalite', 'type' => 'choice', 'unit' => '', 'choicesText' => "DKP\r\nPaslanmaz 304\r\n\r\nDKP\r\nGalvaniz", 'position' => '2'],
        ]);
        self::assertResponseRedirects('/stok/kategoriler', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"Sac" kategorisi eklendi.');

        $category = $this->findByName('Sac');
        self::assertNotNull($category);
        self::assertSame('SAC', $category->getPrefix());
        self::assertSame(Unit::Kilogram, $category->getDefaultUnit());
        self::assertSame('Levha malzemeler', $category->getDescription());
        self::assertTrue($category->isActive());

        $attributes = $category->getAttributes()->toArray();
        self::assertCount(2, $attributes);
        self::assertSame('Kalınlık', $attributes[0]->getName());
        self::assertSame(AttributeType::Number, $attributes[0]->getType());
        self::assertSame('mm', $attributes[0]->getUnit());
        self::assertTrue($attributes[0]->isRequired());
        self::assertSame(1, $attributes[0]->getPosition());
        self::assertSame('Kalite', $attributes[1]->getName());
        self::assertSame(['DKP', 'Paslanmaz 304', 'Galvaniz'], $attributes[1]->getChoices(), 'Boş ve tekrar eden satırlar atılır');
        self::assertFalse($attributes[1]->isRequired());
        self::assertSame(2, $attributes[1]->getPosition());
    }

    public function testFormRendersPrototypeAndTypeLabels(): void
    {
        $this->client->loginUser($this->depo);
        $crawler = $this->client->request('GET', '/stok/kategoriler/yeni');
        self::assertSelectorExists('template[data-collection-target="prototype"]');
        self::assertStringContainsString('category[attributes][__name__][name]', $crawler->filter('template')->html());
        self::assertStringContainsString('Seçim listesi', $crawler->filter('template')->html());
        self::assertSelectorTextContains('main', 'Stok kodlarının başı: SAC → SAC-0001');
        self::assertSelectorNotExists('input[name="category[active]"]', 'Yeni kategori her zaman aktif');
    }

    public function testPrefixIsTransliteratedAndUppercased(): void
    {
        $this->client->loginUser($this->depo);
        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', ['name' => 'Şaft', 'prefix' => ' şaft ', 'defaultUnit' => 'adet']);
        self::assertResponseRedirects('/stok/kategoriler', 303);
        self::assertSame('SAFT', $this->findByName('Şaft')->getPrefix());
    }

    public function testValidationErrors(): void
    {
        $this->client->loginUser($this->depo);
        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', ['name' => '', 'prefix' => 'S1'], [
            0 => ['name' => '', 'type' => 'number'],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Kategori adı boş olamaz.');
        self::assertSelectorTextContains('main', 'Kısaltma 2–5 harf olmalı (örn. SAC).');
        self::assertSelectorTextContains('#category-attributes', 'Alan adı boş olamaz.');
        self::assertSelectorCount(1, '#category-attributes > li', 'Gönderilen satır hatalarıyla geri gelir');

        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', ['name' => 'Sac', 'prefix' => 'SACLAR']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Kısaltma 2–5 harf olmalı');
        self::assertNull($this->findByName('Sac'));
    }

    public function testChoiceAttributeNeedsTwoOptions(): void
    {
        $this->client->loginUser($this->depo);
        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', ['name' => 'Sac', 'prefix' => 'SAC'], [
            0 => ['name' => 'Kalite', 'type' => 'choice', 'choicesText' => "DKP\n\n DKP "],
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#category-attributes', 'Seçim listesi için en az 2 seçenek yazın');
        self::assertNull($this->findByName('Sac'));

        // Sayı alanı için seçenek gerekmez.
        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', ['name' => 'Sac', 'prefix' => 'SAC'], [
            0 => ['name' => 'Kalınlık', 'type' => 'number', 'unit' => 'mm'],
        ]);
        self::assertResponseRedirects('/stok/kategoriler', 303);
    }

    public function testDuplicateNameAndPrefixAreRejected(): void
    {
        $this->makeCategory('Sac', 'SAC');
        $this->client->loginUser($this->depo);

        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', ['name' => 'Sac', 'prefix' => 'sac']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu kategori zaten var.');
        self::assertSelectorTextContains('main', 'Bu kısaltma başka bir kategoride kullanılıyor.');
        self::assertCount(1, $this->em->getRepository(Category::class)->findAll());
    }

    public function testEditRenamesAddsAndRemovesAttributes(): void
    {
        $category = $this->makeCategory('Sac', 'SAC', [
            'Kalınlık' => [AttributeType::Number, 'mm'],
            'Kalite' => [AttributeType::Choice, null, ['DKP', 'Paslanmaz 304']],
            'Not' => [AttributeType::Text],
        ]);
        $keptId = $category->getAttributes()[0]->getId();
        $this->client->loginUser($this->depo);

        $crawler = $this->client->request('GET', '/stok/kategoriler/'.$category->getId().'/duzenle');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, '#category-attributes > li');
        self::assertSame('DKP'."\n".'Paslanmaz 304', $crawler->filter('textarea[name="category[attributes][1][choicesText]"]')->text(null, false));

        // Kalite (1) kaldırılır, Kalınlık yeniden adlandırılır, yeni alan (5) eklenir.
        $values = $crawler->selectButton('Değişiklikleri kaydet')->form()->getPhpValues();
        unset($values['category']['attributes'][1]);
        $values['category']['name'] = 'Sac levha';
        $values['category']['attributes'][0]['name'] = 'Et kalınlığı';
        $values['category']['attributes'][5] = ['name' => 'Yüzey', 'type' => 'choice', 'choicesText' => "Mat\nParlak", 'position' => '4'];
        $this->client->request('POST', '/stok/kategoriler/'.$category->getId().'/duzenle', $values);
        self::assertResponseRedirects('/stok/kategoriler', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"Sac levha" kategorisi güncellendi.');

        $category = $this->findByName('Sac levha');
        $names = array_map(static fn ($a) => $a->getName(), $category->getAttributes()->toArray());
        self::assertSame(['Et kalınlığı', 'Not', 'Yüzey'], $names);
        self::assertSame($keptId, $category->getAttributes()[0]->getId(), 'Mevcut alan güncellenir, yeniden oluşturulmaz (kart değerleri id ile bağlı)');
        self::assertSame([1, 2, 3], array_map(static fn ($a) => $a->getPosition(), $category->getAttributes()->toArray()), 'Sıra boşluksuz yeniden numaralanır');
        self::assertCount(3, $this->em->getRepository(\App\Entity\CategoryAttribute::class)->findAll(), 'Kaldırılan alan veritabanından silinir');
    }

    public function testRemovingAttributeUsedByStockCardsKeepsTheCard(): void
    {
        $category = $this->makeCategory('Sac', 'SAC', ['Kalınlık' => [AttributeType::Number, 'mm']]);
        $attribute = $category->getAttributes()[0];
        $item = $this->makeStockItem($category, 'DKP sac', '0', null, static fn ($i) => $i->setAttributeValue($attribute, '2'));
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/kategoriler/'.$category->getId().'/duzenle');
        self::assertSelectorExists('#category-attributes > li[data-usage="1"][data-name="Kalınlık"]', 'JS silmeden önce uyarır');

        $this->submitCategory('/stok/kategoriler/'.$category->getId().'/duzenle', 'Değişiklikleri kaydet', [], []);
        self::assertResponseRedirects('/stok/kategoriler', 303);

        $category = $this->findByName('Sac');
        self::assertCount(0, $category->getAttributes());
        $item = $this->reload($item);
        self::assertSame([], $item->getFormattedAttributes(), 'Değer artık görünmez');
        self::assertSame([], $item->getAttributeValues(), 'Sahipsiz değer karttan da silinir');
    }

    public function testTypeOfAttributeWithValuesCannotChange(): void
    {
        $category = $this->makeCategory('Sac', 'SAC', ['Kalite' => [AttributeType::Text], 'Not' => [AttributeType::Text]]);
        [$quality] = $category->getAttributes()->toArray();
        $item = $this->makeStockItem($category, 'DKP sac', '0', null, static fn ($i) => $i->setAttributeValue($quality, 'Paslanmaz 304'));
        $this->client->loginUser($this->depo);

        $crawler = $this->client->request('GET', '/stok/kategoriler/'.$category->getId().'/duzenle');
        $values = $crawler->selectButton('Değişiklikleri kaydet')->form()->getPhpValues();
        $values['category']['attributes'][0]['type'] = 'number';
        $this->client->request('POST', '/stok/kategoriler/'.$category->getId().'/duzenle', $values);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', '1 stok kartında bu alanın değeri var; türü değiştirilemez.');

        // Değeri olmayan alanın türü değişebilir.
        $values['category']['attributes'][0]['type'] = 'text';
        $values['category']['attributes'][1]['type'] = 'number';
        $this->client->request('POST', '/stok/kategoriler/'.$category->getId().'/duzenle', $values);
        self::assertResponseRedirects('/stok/kategoriler', 303);

        $this->client->request('GET', '/stok/'.$item->getCode());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Paslanmaz 304');
    }

    public function testSimilarCategoryNameIsRejected(): void
    {
        $this->makeCategory('Sac', 'SAC');
        $this->client->loginUser($this->depo);

        $this->submitCategory('/stok/kategoriler/yeni', 'Kategoriyi ekle', ['name' => ' SAC ', 'prefix' => 'SCL']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu kategori zaten var.');
    }

    public function testPrefixIsLockedWhenCategoryHasStockCards(): void
    {
        $category = $this->makeCategory('Sac', 'SAC');
        $this->makeStockItem($category);
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/kategoriler/'.$category->getId().'/duzenle');
        self::assertSelectorExists('input[name="category[prefix]"][disabled]');
        self::assertSelectorTextContains('main', 'Bu kategoride stok kartı olduğu için kısaltma değiştirilemez.');

        // Devre dışı alan elle gönderilse bile yok sayılır.
        $this->submitCategory('/stok/kategoriler/'.$category->getId().'/duzenle', 'Değişiklikleri kaydet', ['name' => 'Sac levha', 'prefix' => 'XYZ']);
        self::assertResponseRedirects('/stok/kategoriler', 303);
        $category = $this->findByName('Sac levha');
        self::assertSame('SAC', $category->getPrefix());
    }

    public function testPrefixCanChangeWhileCategoryHasNoCards(): void
    {
        $category = $this->makeCategory('Sac', 'SAC');
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/kategoriler/'.$category->getId().'/duzenle');
        self::assertSelectorNotExists('input[name="category[prefix]"][disabled]');
        $this->submitCategory('/stok/kategoriler/'.$category->getId().'/duzenle', 'Değişiklikleri kaydet', ['prefix' => 'lvh']);
        self::assertResponseRedirects('/stok/kategoriler', 303);
        self::assertSame('LVH', $this->findByName('Sac')->getPrefix());
    }

    public function testDeactivateAndReactivate(): void
    {
        $category = $this->makeCategory('Sac', 'SAC');
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/kategoriler/'.$category->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['category[active]' => false]);
        self::assertResponseRedirects('/stok/kategoriler', 303);
        self::assertFalse($this->findByName('Sac')->isActive());

        $this->client->request('GET', '/stok/kategoriler/'.$category->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['category[active]' => true]);
        self::assertTrue($this->findByName('Sac')->isActive());
    }

    public function testInvalidEditKeepsSavedNameInTitle(): void
    {
        $category = $this->makeCategory('Sac', 'SAC');
        $this->client->loginUser($this->depo);
        $this->submitCategory('/stok/kategoriler/'.$category->getId().'/duzenle', 'Değişiklikleri kaydet', ['name' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('h1', 'Sac');
    }

    public function testNoDeleteRoute(): void
    {
        $category = $this->makeCategory();
        $this->client->loginUser($this->depo);
        $this->client->request('POST', '/stok/kategoriler/'.$category->getId().'/sil');
        self::assertResponseStatusCodeSame(404);
    }
}
