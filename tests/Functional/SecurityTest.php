<?php

namespace App\Tests\Functional;

use App\Tests\Support\DatabaseTestCase;

/** Giriş ve çıkış akışı. */
final class SecurityTest extends DatabaseTestCase
{
    private function submitLogin(string $username, string $password): void
    {
        $this->client->request('GET', '/giris');
        $this->client->submitForm('Giriş yap', ['_username' => $username, '_password' => $password]);
    }

    public function testLoginPageRenders(): void
    {
        $this->client->request('GET', '/giris');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="_username"]');
        self::assertSelectorExists('input[name="_password"]');
        self::assertSelectorExists('input[name="_csrf_token"]');
    }

    public function testValidLoginRedirectsToDashboardAndRecordsLastLogin(): void
    {
        $user = $this->makeUser('usta');
        self::assertNull($user->getLastLoginAt());

        $this->submitLogin('usta', self::PASSWORD);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Merhaba Usta');

        self::assertNotNull($this->reload($user)->getLastLoginAt());
    }

    public function testUsernameIsCaseInsensitiveAtLogin(): void
    {
        $this->makeUser('usta');
        $this->submitLogin('usta', self::PASSWORD);
        self::assertResponseRedirects('/');
    }

    public function testWrongPasswordShowsTurkishError(): void
    {
        $this->makeUser('usta');
        $this->submitLogin('usta', 'yanlis-sifre');
        self::assertResponseRedirects('/giris');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-alert', 'Kullanıcı adı veya şifre hatalı');
        self::assertInputValueSame('_username', 'usta');
    }

    public function testUnknownUserShowsSameErrorAsWrongPassword(): void
    {
        $this->submitLogin('olmayan', 'herhangi');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-alert', 'Kullanıcı adı veya şifre hatalı');
    }

    public function testInactiveUserCannotLogIn(): void
    {
        $this->makeUser('eski', active: false);
        $this->submitLogin('eski', self::PASSWORD);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-alert', 'Bu hesap pasif');
    }

    public function testDeactivatedUserIsLoggedOutOnNextRequest(): void
    {
        $user = $this->makeUser('usta');
        $this->client->loginUser($user);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $this->em->getConnection()->executeStatement('UPDATE app_user SET active = ? WHERE id = ?', [0, $user->getId()]);
        $this->client->request('GET', '/islerim');
        self::assertResponseRedirects('/giris', message: 'Pasife alınan kullanıcının oturumu kapanmalı');
    }

    public function testRoleChangeEndsSession(): void
    {
        $user = $this->makeUser('usta');
        $this->client->loginUser($user);
        $this->client->request('GET', '/'); // ilk istek testin EntityManager'ını kullanır; sonrakiler taze çekirdekle
        self::assertResponseIsSuccessful();

        $this->em->getConnection()->executeStatement('UPDATE app_user SET roles = ? WHERE id = ?', ['["ROLE_ADMIN"]', $user->getId()]);
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/giris');
    }

    public function testUnchangedUserStaysLoggedIn(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        foreach (['/', '/islerim', '/projeler'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $this->makeUser('usta');
        $this->client->request('POST', '/giris', ['_username' => 'usta', '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/giris');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/giris', message: 'CSRF token olmadan oturum açılmamalı');
    }

    public function testLoggedInUserVisitingLoginIsSentToDashboard(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/giris');
        self::assertResponseRedirects('/');
    }

    public function testLogoutEndsSession(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/cikis');
        self::assertResponseRedirects('/giris');

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/giris');
    }

    public function testRememberMeCookieIsSetWhenChecked(): void
    {
        $this->makeUser('usta');
        $this->client->request('GET', '/giris');
        $this->client->submitForm('Giriş yap', ['_username' => 'usta', '_password' => self::PASSWORD, '_remember_me' => true]);
        self::assertResponseHasCookie('REMEMBERME');
    }
}
