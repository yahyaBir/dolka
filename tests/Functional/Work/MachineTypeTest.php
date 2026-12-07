<?php

namespace App\Tests\Functional\Work;

use App\Entity\MachineType;
use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;

/** Makine tipleri yönetimi (/makine-tipleri). */
final class MachineTypeTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
    }

    private function findByName(string $name): ?MachineType
    {
        $this->em->clear();

        return $this->em->getRepository(MachineType::class)->findOneBy(['name' => $name]);
    }

    public function testWorkerIsForbidden(): void
    {
        $type = $this->makeMachineType();
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/makine-tipleri');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/makine-tipleri/'.$type->getId().'/duzenle');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/makine-tipleri', ['machine_type' => ['name' => 'Sızma']]);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->findByName('Sızma'));
    }

    public function testEmptyList(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/makine-tipleri');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Henüz makine tipi yok');
        self::assertSelectorTextContains('main', 'yeni projelerde seçilemez');
    }

    public function testAdminAddsTypeInline(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/makine-tipleri');
        $this->client->submitForm('Ekle', ['machine_type[name]' => '  Compact Line  ']);
        self::assertResponseRedirects('/makine-tipleri', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '"Compact Line" eklendi');
        self::assertSelectorTextContains('#machine-types', 'Compact Line');

        $created = $this->findByName('Compact Line');
        self::assertNotNull($created, 'Ad kırpılarak kaydedilir');
        self::assertTrue($created->isActive());
    }

    public function testBlankNameIsRejected(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/makine-tipleri');
        $this->client->submitForm('Ekle', ['machine_type[name]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Makine tipi adı boş olamaz');
    }

    public function testDuplicateNameIsRejectedOnCreateAndEdit(): void
    {
        $this->makeMachineType('Rotary Line');
        $other = $this->makeMachineType('Compact Line');
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/makine-tipleri');
        $this->client->submitForm('Ekle', ['machine_type[name]' => 'Rotary Line']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu makine tipi zaten var.');
        self::assertSelectorCount(2, '#machine-types li');

        $this->client->request('GET', '/makine-tipleri/'.$other->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['machine_type[name]' => 'Rotary Line']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu makine tipi zaten var.');
        self::assertSelectorTextContains('h1', 'Compact Line', 'Başlık kaydedilmiş adı gösterir');
        self::assertNotNull($this->findByName('Compact Line'));
    }

    public function testNameDifferingOnlyInCaseOrSpacesIsDuplicate(): void
    {
        $this->makeMachineType('Rotary Line');
        $this->makeMachineType('İnline Dolum');
        $this->client->loginUser($this->admin);

        foreach (['rotary line', '  ROTARY   LINE ', 'inline dolum'] as $name) {
            $this->client->request('GET', '/makine-tipleri');
            $this->client->submitForm('Ekle', ['machine_type[name]' => $name]);
            self::assertResponseStatusCodeSame(422, $name);
            self::assertSelectorTextContains('main', 'Bu makine tipi zaten var.');
        }

        $this->client->request('GET', '/makine-tipleri');
        $this->client->submitForm('Ekle', ['machine_type[name]' => 'Rotary Line 2']);
        self::assertResponseRedirects('/makine-tipleri');
    }

    public function testAdminRenamesAndDeactivatesThenReactivates(): void
    {
        $type = $this->makeMachineType('Dolum Makinesi');
        $this->makeMachineType('Rotary Line');
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/makine-tipleri/'.$type->getId().'/duzenle');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'mevcut projelerde görünmeye devam eder');
        $this->client->submitForm('Değişiklikleri kaydet', [
            'machine_type[name]' => 'Sıvı Dolum Makinesi',
            'machine_type[active]' => false,
        ]);
        self::assertResponseRedirects('/makine-tipleri', 303);

        $updated = $this->findByName('Sıvı Dolum Makinesi');
        self::assertNotNull($updated);
        self::assertFalse($updated->isActive());

        $crawler = $this->client->followRedirect();
        $rows = $crawler->filter('#machine-types li')->each(static fn ($li) => preg_replace('/\s+/', ' ', trim($li->text())));
        self::assertSame(['Rotary Line Rotary Line düzenle Şablon yok', 'Sıvı Dolum Makinesi Pasif Sıvı Dolum Makinesi düzenle Şablon yok'], $rows, 'Aktifler önce, pasif rozetli');

        $this->client->request('GET', '/makine-tipleri/'.$type->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['machine_type[active]' => true]);
        self::assertTrue($this->findByName('Sıvı Dolum Makinesi')->isActive());
    }

    public function testNoDeleteRoute(): void
    {
        $type = $this->makeMachineType();
        $this->client->loginUser($this->admin);
        $this->client->request('POST', '/makine-tipleri/'.$type->getId().'/sil');
        self::assertResponseStatusCodeSame(404);
    }
}
