<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccessControlTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $tool = new SchemaTool($this->em);
        $meta = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($meta);
        $tool->createSchema($meta);
    }

    private function makeUser(string $username, string $role, bool $active = true): User
    {
        $user = (new User())->setUsername($username)->setFullName(ucfirst($username).' Test')
            ->setPrimaryRole($role)->setActive($active);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, 'secret123'));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/giris');
    }

    public function testLoginWithValidCredentials(): void
    {
        $this->makeUser('usta', User::ROLE_USER);
        $this->client->request('GET', '/giris');
        $this->client->submitForm('Giriş yap', ['_username' => 'usta', '_password' => 'secret123']);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Merhaba Usta');
    }

    public function testInactiveUserCannotLogIn(): void
    {
        $this->makeUser('eski', User::ROLE_USER, active: false);
        $this->client->request('GET', '/giris');
        $this->client->submitForm('Giriş yap', ['_username' => 'eski', '_password' => 'secret123']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.form-alert', 'Bu hesap pasif');
    }

    public function testWorkerCannotManageUsers(): void
    {
        $this->client->loginUser($this->makeUser('usta', User::ROLE_USER));
        $this->client->request('GET', '/kullanicilar');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCanCreateUser(): void
    {
        $this->client->loginUser($this->makeUser('patron', User::ROLE_ADMIN));
        $this->client->request('GET', '/kullanicilar/yeni');
        $this->client->submitForm('Kullanıcıyı ekle', [
            'user[fullName]' => 'Ayşe Demir',
            'user[username]' => 'ayse.demir',
            'user[primaryRole]' => User::ROLE_DEPO,
            'user[plainPassword][first]' => 'parola1',
            'user[plainPassword][second]' => 'parola1',
        ]);
        self::assertResponseRedirects('/kullanicilar');

        $created = $this->em->getRepository(User::class)->findOneBy(['username' => 'ayse.demir']);
        self::assertNotNull($created);
        self::assertContains(User::ROLE_DEPO, $created->getRoles());
    }

    public function testLastAdminCannotBeDemoted(): void
    {
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->client->loginUser($admin);
        $this->client->request('GET', '/kullanicilar/'.$admin->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['user[primaryRole]' => User::ROLE_USER]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-alert', 'en az bir aktif yönetici');
    }

    public function testAdminCanBeDemotedWhenAnotherAdminExists(): void
    {
        $this->makeUser('ikinci', User::ROLE_ADMIN);
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->client->loginUser($admin);
        $this->client->request('GET', '/kullanicilar/'.$admin->getId().'/duzenle');
        $this->client->submitForm('Değişiklikleri kaydet', ['user[primaryRole]' => User::ROLE_USER]);
        self::assertResponseRedirects('/kullanicilar');
    }
}
