<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\Department;
use App\Tests\Support\DatabaseTestCase;

/** Yöneticinin kullanıcı listeleme, ekleme ve düzenleme akışları. */
final class UserManagementTest extends DatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->client->loginUser($this->admin);
    }

    private function editUrl(User $user): string
    {
        return '/kullanicilar/'.$user->getId().'/duzenle';
    }

    // --- Liste ---

    public function testListShowsActiveUsersByDefault(): void
    {
        $this->makeUser('aktif');
        $this->makeUser('pasif', active: false);

        $this->client->request('GET', '/kullanicilar');
        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextContains('table td', 'Aktif Test');
        self::assertAnySelectorTextNotContains('table td', 'Pasif Test');
    }

    public function testStatusFilter(): void
    {
        $this->makeUser('aktif');
        $this->makeUser('pasif', active: false);

        $this->client->request('GET', '/kullanicilar?durum=inactive');
        self::assertAnySelectorTextContains('table td', 'Pasif Test');
        self::assertAnySelectorTextNotContains('table td', 'Aktif Test');

        $this->client->request('GET', '/kullanicilar?durum=all');
        self::assertSelectorCount(3, 'table tbody tr');
    }

    public function testSearchByNameOrUsernameIsCaseInsensitive(): void
    {
        $this->makeUser('mehmet');
        $this->makeUser('ayse');

        $this->client->request('GET', '/kullanicilar?q=MEHM');
        self::assertSelectorCount(1, 'table tbody tr');
        self::assertSelectorTextContains('table tbody', 'Mehmet Test');
    }

    public function testSearchHandlesTurkishCapitals(): void
    {
        $this->makeUser('isik')->setFullName('IŞIK Yılmaz');
        $this->makeUser('ilker')->setFullName('İlker Şahin');
        $this->em->flush();

        $this->client->request('GET', '/kullanicilar?q='.urlencode('ışık'));
        self::assertSelectorCount(1, 'table tbody tr');
        $this->client->request('GET', '/kullanicilar?q='.urlencode('ilker'));
        self::assertSelectorTextContains('table tbody', 'İlker Şahin');
    }

    public function testEmptySearchShowsHelpfulMessage(): void
    {
        $this->client->request('GET', '/kullanicilar?q=hicbiri');
        self::assertSelectorTextContains('main', 'Aramaya uyan kullanıcı yok');
    }

    // --- Ekleme ---

    public function testCreateUserWithAllFields(): void
    {
        $this->client->request('GET', '/kullanicilar/yeni');
        $this->client->submitForm('Kullanıcıyı ekle', [
            'user[fullName]' => 'Ayşe Demir',
            'user[username]' => 'Ayşe.Demir',
            'user[department]' => Department::Warehouse->value,
            'user[primaryRole]' => User::ROLE_DEPO,
            'user[phone]' => '0555 111 22 33',
            'user[plainPassword][first]' => 'parola1',
            'user[plainPassword][second]' => 'parola1',
        ]);
        self::assertResponseRedirects('/kullanicilar');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Ayşe Demir eklendi');

        $created = $this->em->getRepository(User::class)->findOneBy(['username' => 'ayse.demir']);
        self::assertNotNull($created, 'Kullanıcı adı sadeleştirilmiş olarak kaydedilmeli');
        self::assertSame(Department::Warehouse, $created->getDepartment());
        self::assertSame(User::ROLE_DEPO, $created->getPrimaryRole());
        self::assertTrue($created->isActive());
        self::assertTrue($this->passwordMatches($created, 'parola1'));
        self::assertNotSame('parola1', $created->getPassword(), 'Şifre düz metin saklanmamalı');
    }

    public function testCreateWithEmptyFormShowsErrors(): void
    {
        $this->client->request('GET', '/kullanicilar/yeni');
        $this->client->submitForm('Kullanıcıyı ekle');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Ad soyad boş olamaz');
        self::assertSelectorTextContains('main', 'Kullanıcı adı boş olamaz');
        self::assertSelectorTextContains('main', 'Şifre boş olamaz');
    }

    public function testCreateWithDuplicateUsernameIsRejected(): void
    {
        $this->makeUser('mehmet');
        $this->client->request('GET', '/kullanicilar/yeni');
        $this->client->submitForm('Kullanıcıyı ekle', [
            'user[fullName]' => 'Başka Mehmet',
            'user[username]' => 'MEHMET',
            'user[plainPassword][first]' => 'parola1',
            'user[plainPassword][second]' => 'parola1',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bu kullanıcı adı zaten kullanılıyor');
    }

    public function testCreateWithMismatchedPasswordsIsRejected(): void
    {
        $this->client->request('GET', '/kullanicilar/yeni');
        $this->client->submitForm('Kullanıcıyı ekle', [
            'user[fullName]' => 'Ali Veli',
            'user[username]' => 'ali',
            'user[plainPassword][first]' => 'parola1',
            'user[plainPassword][second]' => 'parola2',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Şifreler eşleşmiyor');
    }

    public function testCreateWithShortPasswordOrInvalidUsernameIsRejected(): void
    {
        $this->client->request('GET', '/kullanicilar/yeni');
        $this->client->submitForm('Kullanıcıyı ekle', [
            'user[fullName]' => 'Ali Veli',
            'user[username]' => 'ali veli!',
            'user[plainPassword][first]' => '123',
            'user[plainPassword][second]' => '123',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'en az 6 karakter');
        self::assertSelectorTextContains('main', 'Yalnızca küçük harf, rakam');
    }

    // --- Düzenleme ---

    public function testEditKeepsPasswordWhenLeftBlank(): void
    {
        $user = $this->makeUser('usta');
        $this->client->request('GET', $this->editUrl($user));
        $this->client->submitForm('Değişiklikleri kaydet', [
            'user[fullName]' => 'Usta Yeni Ad',
            'user[department]' => Department::Assembly->value,
        ]);
        self::assertResponseRedirects('/kullanicilar');

        $user = $this->reload($user);
        self::assertSame('Usta Yeni Ad', $user->getFullName());
        self::assertSame(Department::Assembly, $user->getDepartment());
        self::assertTrue($this->passwordMatches($user, self::PASSWORD), 'Boş bırakılan şifre değişmemeli');
    }

    public function testEditChangesPassword(): void
    {
        $user = $this->makeUser('usta');
        $this->client->request('GET', $this->editUrl($user));
        $this->client->submitForm('Değişiklikleri kaydet', [
            'user[plainPassword][first]' => 'yeniparola',
            'user[plainPassword][second]' => 'yeniparola',
        ]);
        self::assertResponseRedirects('/kullanicilar');
        self::assertTrue($this->passwordMatches($this->reload($user), 'yeniparola'));
    }

    public function testDeactivatedUserCanNoLongerLogIn(): void
    {
        $user = $this->makeUser('usta');
        $this->client->request('GET', $this->editUrl($user));
        $this->client->submitForm('Değişiklikleri kaydet', ['user[active]' => false]);
        self::assertFalse($this->reload($user)->isActive());

        $this->client->request('GET', '/cikis');
        $this->client->request('GET', '/giris');
        $this->client->submitForm('Giriş yap', ['_username' => 'usta', '_password' => self::PASSWORD]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-alert', 'Bu hesap pasif');
    }

    public function testEditUnknownUserReturns404(): void
    {
        $this->client->request('GET', '/kullanicilar/99999/duzenle');
        self::assertResponseStatusCodeSame(404);
    }

    // --- Son yönetici koruması ---

    public function testLastAdminCannotBeDemoted(): void
    {
        $this->client->request('GET', $this->editUrl($this->admin));
        $this->client->submitForm('Değişiklikleri kaydet', ['user[primaryRole]' => User::ROLE_USER]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-alert', 'en az bir aktif yönetici');
        self::assertTrue($this->reload($this->admin)->isAdmin());
    }

    public function testLastAdminCannotBeDeactivated(): void
    {
        $this->client->request('GET', $this->editUrl($this->admin));
        $this->client->submitForm('Değişiklikleri kaydet', ['user[active]' => false]);
        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->reload($this->admin)->isActive());
    }

    public function testAdminCanBeDemotedWhenAnotherAdminExists(): void
    {
        $this->makeUser('ikinci', User::ROLE_ADMIN);
        $this->client->request('GET', $this->editUrl($this->admin));
        $this->client->submitForm('Değişiklikleri kaydet', ['user[primaryRole]' => User::ROLE_USER]);
        self::assertResponseRedirects('/kullanicilar');
        self::assertFalse($this->reload($this->admin)->isAdmin());
    }

    public function testInactiveAdminDoesNotCountAsRemainingAdmin(): void
    {
        $this->makeUser('pasifyonetici', User::ROLE_ADMIN, active: false);
        $this->client->request('GET', $this->editUrl($this->admin));
        $this->client->submitForm('Değişiklikleri kaydet', ['user[primaryRole]' => User::ROLE_USER]);
        self::assertResponseStatusCodeSame(422);
    }
}
