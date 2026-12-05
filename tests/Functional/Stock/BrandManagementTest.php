<?php

namespace App\Tests\Functional\Stock;

use App\Entity\Brand;
use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;

/** Marka yönetimi (/stok/markalar). */
final class BrandManagementTest extends DatabaseTestCase
{
    private User $depo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->depo = $this->makeUser('depocu', User::ROLE_DEPO);
    }

    private function makeBrand(string $name, bool $active = true): Brand
    {
        $brand = (new Brand($name))->setActive($active);
        $this->em->persist($brand);
        $this->em->flush();

        return $brand;
    }

    private function findByName(string $name): ?Brand
    {
        $this->em->clear();

        return $this->em->getRepository(Brand::class)->findOneBy(['name' => $name]);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/stok/markalar');
        self::assertResponseRedirects('/giris');
    }

    public function testWorkerIsForbidden(): void
    {
        $brand = $this->makeBrand('Festo');
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/stok/markalar');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/stok/markalar/'.$brand->getId().'/duzenle');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/stok/markalar', ['brand' => ['name' => 'SMC']]);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->findByName('SMC'));
    }

    public function testDepoAndAdminCanOpen(): void
    {
        foreach ([$this->depo, $this->makeUser('patron', User::ROLE_ADMIN)] as $user) {
            $this->client->loginUser($user);
            $this->client->request('GET', '/stok/markalar');
            self::assertResponseIsSuccessful();
        }
        self::assertSelectorTextContains('main', 'Henüz marka yok');
    }

    public function testAddInline(): void
    {
        $this->client->loginUser($this->depo);
        $this->client->request('GET', '/stok/markalar');
        $this->client->submitForm('Ekle', ['brand[name]' => '  Festo  ']);
        self::assertResponseRedirects('/stok/markalar', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"Festo" eklendi');
        self::assertSelectorTextContains('#brands', 'Festo');

        $brand = $this->findByName('Festo');
        self::assertNotNull($brand);
        self::assertTrue($brand->isActive());
    }

    public function testBlankNameIsRejected(): void
    {
        $this->client->loginUser($this->depo);
        $this->client->request('GET', '/stok/markalar');
        $this->client->submitForm('Ekle', ['brand[name]' => '   ']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Marka adı boş olamaz.');
    }

    public function testDuplicateNamesAreRejectedIgnoringCaseAndSpaces(): void
    {
        $this->makeBrand('Festo');
        $other = $this->makeBrand('SMC');
        $this->client->loginUser($this->depo);

        foreach (['Festo', 'festo', '  FESTO '] as $name) {
            $this->client->request('GET', '/stok/markalar');
            $this->client->submitForm('Ekle', ['brand[name]' => $name]);
            self::assertResponseStatusCodeSame(422, $name);
            self::assertSelectorTextContains('main', 'Bu marka zaten var.');
        }
        self::assertSelectorCount(2, '#brands li');

        $this->client->request('GET', '/stok/markalar/'.$other->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['brand[name]' => 'festo']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu marka zaten var.');
        self::assertSelectorTextContains('h1', 'SMC');
    }

    public function testRenameDeactivateAndReactivate(): void
    {
        $brand = $this->makeBrand('Siemens');
        $this->makeBrand('Omron');
        $this->client->loginUser($this->depo);

        $this->client->request('GET', '/stok/markalar/'.$brand->getId().'/duzenle');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Değişiklikleri kaydet', ['brand[name]' => 'Siemens AG', 'brand[active]' => false]);
        self::assertResponseRedirects('/stok/markalar', 303);
        $updated = $this->findByName('Siemens AG');
        self::assertFalse($updated->isActive());

        $crawler = $this->client->followRedirect();
        $rows = $crawler->filter('#brands li')->each(static fn ($li) => preg_replace('/\s+/', ' ', trim($li->text())));
        self::assertSame(['Omron Omron düzenle', 'Siemens AG Pasif Siemens AG düzenle'], $rows, 'Aktifler önce, pasif rozetli');

        $this->client->request('GET', '/stok/markalar/'.$brand->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['brand[active]' => true]);
        self::assertTrue($this->findByName('Siemens AG')->isActive());
    }

    public function testNoDeleteRoute(): void
    {
        $brand = $this->makeBrand('Festo');
        $this->client->loginUser($this->depo);
        $this->client->request('POST', '/stok/markalar/'.$brand->getId().'/sil');
        self::assertResponseStatusCodeSame(404);
    }
}
