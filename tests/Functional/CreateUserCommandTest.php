<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateUserCommandTest extends DatabaseTestCase
{
    private function tester(): CommandTester
    {
        return new CommandTester((new Application(self::$kernel))->find('app:user:create'));
    }

    public function testCreatesAdmin(): void
    {
        $tester = $this->tester();
        $status = $tester->execute(['username' => 'Yonetici', 'fullName' => 'İlk Yönetici', '--admin' => true, '--password' => 'guclu123']);

        self::assertSame(Command::SUCCESS, $status);
        $user = $this->em->getRepository(User::class)->findOneBy(['username' => 'yonetici']);
        self::assertNotNull($user);
        self::assertTrue($user->isAdmin());
        self::assertTrue($this->passwordMatches($user, 'guclu123'));
    }

    public function testCreatesWorkerByDefault(): void
    {
        $this->tester()->execute(['username' => 'usta', 'fullName' => 'Usta Bir', '--password' => 'guclu123']);
        self::assertSame(User::ROLE_USER, $this->em->getRepository(User::class)->findOneBy(['username' => 'usta'])->getPrimaryRole());
    }

    public function testRejectsShortPassword(): void
    {
        $tester = $this->tester();
        self::assertSame(Command::FAILURE, $tester->execute(['username' => 'usta', 'fullName' => 'Usta', '--password' => '123']));
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testRejectsDuplicateUsername(): void
    {
        $this->makeUser('usta');
        $tester = $this->tester();
        self::assertSame(Command::FAILURE, $tester->execute(['username' => 'usta', 'fullName' => 'Usta', '--password' => 'guclu123']));
        self::assertStringContainsString('zaten kullanılıyor', $tester->getDisplay());
    }
}
