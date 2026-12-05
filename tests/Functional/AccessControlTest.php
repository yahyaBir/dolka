<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Hangi rol hangi sayfaya girebilir? */
final class AccessControlTest extends DatabaseTestCase
{
    #[DataProvider('protectedPages')]
    public function testAnonymousIsRedirectedToLogin(string $url): void
    {
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/giris');
    }

    public static function protectedPages(): iterable
    {
        yield 'genel bakış' => ['/'];
        yield 'kullanıcılar' => ['/kullanicilar'];
        yield 'kullanıcı ekle' => ['/kullanicilar/yeni'];
    }

    #[DataProvider('nonAdminRoles')]
    public function testNonAdminCannotManageUsers(string $role): void
    {
        $this->client->loginUser($this->makeUser('usta', $role));

        foreach (['/kullanicilar', '/kullanicilar/yeni', '/kullanicilar/1/duzenle'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public static function nonAdminRoles(): iterable
    {
        yield 'çalışan' => [User::ROLE_USER];
        yield 'depo sorumlusu' => [User::ROLE_DEPO];
    }

    #[DataProvider('allRoles')]
    public function testEveryRoleSeesDashboard(string $role): void
    {
        $this->client->loginUser($this->makeUser('usta', $role));
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
    }

    public static function allRoles(): iterable
    {
        yield 'çalışan' => [User::ROLE_USER];
        yield 'depo sorumlusu' => [User::ROLE_DEPO];
        yield 'yönetici' => [User::ROLE_ADMIN];
    }

    public function testUsersMenuOnlyVisibleToAdmin(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('nav a[href="/kullanicilar"]');

        $this->client->loginUser($this->makeUser('patron', User::ROLE_ADMIN));
        $this->client->request('GET', '/');
        self::assertSelectorExists('nav a[href="/kullanicilar"]');
    }
}
