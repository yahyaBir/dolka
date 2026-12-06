<?php

namespace App\Tests\Functional\Stock;

use App\Entity\Supplier;
use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;

/** Tedarikçi yönetimi (/stok/tedarikciler). */
final class SupplierManagementTest extends DatabaseTestCase
{
    private User $depo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->depo = $this->makeUser('depocu', User::ROLE_DEPO);
    }

    private function makeSupplier(string $name, ?string $contact = null, ?string $phone = null, ?string $email = null, bool $active = true): Supplier
    {
        $supplier = (new Supplier($name))->setContactName($contact)->setPhone($phone)->setEmail($email)->setActive($active);
        $this->em->persist($supplier);
        $this->em->flush();

        return $supplier;
    }

    private function findByName(string $name): ?Supplier
    {
        $this->em->clear();

        return $this->em->getRepository(Supplier::class)->findOneBy(['name' => $name]);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        foreach (['/stok/tedarikciler', '/stok/tedarikciler/yeni'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/giris');
        }
    }

    public function testWorkerIsForbidden(): void
    {
        $supplier = $this->makeSupplier('Özkan Hırdavat');
        $this->client->loginUser($this->makeUser('usta'));

        foreach (['/stok/tedarikciler', '/stok/tedarikciler/yeni', '/stok/tedarikciler/'.$supplier->getId().'/duzenle'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
        $this->client->request('POST', '/stok/tedarikciler/yeni', ['supplier' => ['name' => 'Sızma']]);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->findByName('Sızma'));
    }

    public function testDepoAndAdminCanOpen(): void
    {
        foreach ([$this->depo, $this->makeUser('patron', User::ROLE_ADMIN)] as $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', '/stok/tedarikciler');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', 'Henüz tedarikçi yok');
            self::assertSelectorExists('main a[href="/stok/tedarikciler/yeni"]');
        }
    }

    public function testCreateSupplier(): void
    {
        $this->client->loginUser($this->depo);
        $this->client->request('GET', '/stok/tedarikciler/yeni');
        self::assertSelectorExists('input[name="supplier[phone]"][inputmode="tel"]');
        self::assertSelectorNotExists('input[name="supplier[active]"]');
        $this->client->submitForm('Tedarikçiyi ekle', [
            'supplier[name]' => '  Özkan Hırdavat ',
            'supplier[contactName]' => 'Mehmet Özkan',
            'supplier[phone]' => '0532 111 22 33',
            'supplier[email]' => 'satis@ozkan.example',
            'supplier[notes]' => 'Vadeli çalışır.',
        ]);
        self::assertResponseRedirects('/stok/tedarikciler', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"Özkan Hırdavat" eklendi.');
        self::assertSelectorExists('#suppliers a[href="tel:05321112233"]');
        self::assertSelectorExists('#suppliers a[href="mailto:satis@ozkan.example"]');

        $supplier = $this->findByName('Özkan Hırdavat');
        self::assertSame('Mehmet Özkan', $supplier->getContactName());
        self::assertSame('0532 111 22 33', $supplier->getPhone());
        self::assertSame('Vadeli çalışır.', $supplier->getNotes());
        self::assertTrue($supplier->isActive());
    }

    public function testOnlyNameIsRequired(): void
    {
        $this->client->loginUser($this->depo);
        $this->client->request('GET', '/stok/tedarikciler/yeni');
        $this->client->submitForm('Tedarikçiyi ekle', ['supplier[name]' => 'Bossan']);
        self::assertResponseRedirects('/stok/tedarikciler', 303);
        $supplier = $this->findByName('Bossan');
        self::assertNull($supplier->getContactName());
        self::assertNull($supplier->getPhone());
        self::assertNull($supplier->getEmail());
    }

    public function testValidationErrors(): void
    {
        $this->client->loginUser($this->depo);
        $this->client->request('GET', '/stok/tedarikciler/yeni');
        $this->client->submitForm('Tedarikçiyi ekle', ['supplier[name]' => '', 'supplier[email]' => 'gecersiz']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Firma adı boş olamaz.');
        self::assertSelectorTextContains('main', 'Geçerli bir e-posta adresi yazın.');
    }

    public function testDuplicateNameIsRejected(): void
    {
        $this->makeSupplier('Özkan Hırdavat');
        $other = $this->makeSupplier('Bossan');
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/tedarikciler/yeni');
        $this->client->submitForm('Tedarikçiyi ekle', ['supplier[name]' => ' özkan  HIRDAVAT']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu tedarikçi zaten var.');

        $this->client->request('GET', '/stok/tedarikciler/'.$other->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['supplier[name]' => 'Özkan Hırdavat']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu tedarikçi zaten var.');
        self::assertSelectorTextContains('h1', 'Bossan');
    }

    public function testEditDeactivateAndReactivate(): void
    {
        $supplier = $this->makeSupplier('Bossan', 'Ali Veli', '0212 000 00 00');
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/tedarikciler/'.$supplier->getId().'/duzenle');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Değişiklikleri kaydet', [
            'supplier[contactName]' => '',
            'supplier[phone]' => '0212 999 99 99',
            'supplier[active]' => false,
        ]);
        self::assertResponseRedirects('/stok/tedarikciler', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"Bossan" güncellendi.');
        self::assertSelectorTextContains('#suppliers', 'Pasif');

        $updated = $this->findByName('Bossan');
        self::assertNull($updated->getContactName());
        self::assertSame('0212 999 99 99', $updated->getPhone());
        self::assertFalse($updated->isActive());

        $this->client->request('GET', '/stok/tedarikciler/'.$supplier->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['supplier[active]' => true]);
        self::assertTrue($this->findByName('Bossan')->isActive());
    }

    public function testSearchByNameOrContact(): void
    {
        $this->makeSupplier('Özkan Hırdavat', 'Mehmet');
        $this->makeSupplier('Bossan', 'Ayşe Kaya');
        $this->makeSupplier('Kaya Metal', null, null, null, false);
        $this->client->loginUser($this->depo);

        $crawler = $this->client->request('GET', '/stok/tedarikciler?q=kaya');
        $names = $crawler->filter('#suppliers tbody tr td:first-child')->each(static fn ($td) => trim($td->text()));
        self::assertSame(['Bossan', 'Kaya Metal'], $names, 'Ad veya yetkiliye göre, aktifler önce');

        $this->client->request('GET', '/stok/tedarikciler?q=yokboyle');
        self::assertSelectorTextContains('main', 'Aramaya uyan tedarikçi yok');

        $crawler = $this->client->request('GET', '/stok/tedarikciler');
        self::assertCount(3, $crawler->filter('#suppliers tbody tr'));
    }

    public function testNoDeleteRoute(): void
    {
        $supplier = $this->makeSupplier('Bossan');
        $this->client->loginUser($this->depo);
        $this->client->request('POST', '/stok/tedarikciler/'.$supplier->getId().'/sil');
        self::assertResponseStatusCodeSame(404);
    }
}
