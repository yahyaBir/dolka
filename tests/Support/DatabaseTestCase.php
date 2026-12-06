<?php

namespace App\Tests\Support;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fonksiyonel testlerin ortak tabanı: her testten önce boş bir şema kurar
 * ve kullanıcı oluşturmak için yardımcılar sağlar.
 */
abstract class DatabaseTestCase extends WebTestCase
{
    protected const PASSWORD = 'secret123';

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $tool = new SchemaTool($this->em);
        $meta = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($meta);
        $tool->createSchema($meta);
    }

    protected function makeUser(string $username, string $role = User::ROLE_USER, bool $active = true, string $password = self::PASSWORD): User
    {
        $user = (new User())
            ->setUsername($username)
            ->setFullName(ucfirst($username).' Test')
            ->setPrimaryRole($role)
            ->setActive($active);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function reload(User $user): User
    {
        $this->em->clear();

        return $this->em->getRepository(User::class)->find($user->getId());
    }

    protected function passwordMatches(User $user, string $plain): bool
    {
        return static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $plain);
    }
}
