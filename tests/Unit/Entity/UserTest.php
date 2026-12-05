<?php

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use App\Enum\Department;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testNewUserIsActiveWorkerWithCreationDate(): void
    {
        $user = new User();

        self::assertTrue($user->isActive());
        self::assertSame([User::ROLE_USER], $user->getRoles());
        self::assertSame(User::ROLE_USER, $user->getPrimaryRole());
        self::assertFalse($user->isAdmin());
        self::assertNull($user->getLastLoginAt());
        self::assertEqualsWithDelta(time(), $user->getCreatedAt()->getTimestamp(), 5);
    }

    public function testUsernameIsTrimmedAndLowercased(): void
    {
        $user = (new User())->setUsername('  Ahmet.YILMAZ ');

        self::assertSame('ahmet.yilmaz', $user->getUsername());
        self::assertSame('ahmet.yilmaz', $user->getUserIdentifier());
    }

    #[DataProvider('turkishUsernameProvider')]
    public function testUsernameTransliteratesTurkishCharacters(string $input, string $expected): void
    {
        self::assertSame($expected, (new User())->setUsername($input)->getUsername());
    }

    public static function turkishUsernameProvider(): iterable
    {
        yield 'büyük harf' => ['ÇAĞRI', 'cagri'];
        yield 'noktalı İ' => ['İlker.Şahin', 'ilker.sahin'];
        yield 'küçük harf' => ['gülşen.öğüt', 'gulsen.ogut'];
    }

    public function testFullNameIsTrimmed(): void
    {
        self::assertSame('Ayşe Demir', (new User())->setFullName('  Ayşe Demir  ')->getFullName());
    }

    #[DataProvider('initialsProvider')]
    public function testInitials(string $fullName, string $expected): void
    {
        $user = (new User())->setUsername('kullanici')->setFullName($fullName);

        self::assertSame($expected, $user->getInitials());
    }

    public static function initialsProvider(): iterable
    {
        yield 'iki kelime' => ['Mehmet Kaya', 'MK'];
        yield 'üç kelime, ilk ve son' => ['Ali Rıza Öztürk', 'AÖ'];
        yield 'tek kelime' => ['Hasan', 'H'];
        yield 'türkçe küçük ı ve ç' => ['ışıl çelik', 'IÇ'];
        yield 'türkçe küçük i → İ' => ['ilker işçi', 'İİ'];
        yield 'fazla boşluk' => ['  Zeynep    Ak  ', 'ZA'];
    }

    public function testInitialsFallBackToUsernameWhenNameEmpty(): void
    {
        self::assertSame('K', (new User())->setUsername('kullanici')->getInitials());
    }

    #[DataProvider('roleProvider')]
    public function testPrimaryRoleRoundTrip(string $role, array $expectedRoles, string $label, bool $isAdmin): void
    {
        $user = (new User())->setPrimaryRole($role);

        self::assertSame($role, $user->getPrimaryRole());
        self::assertEqualsCanonicalizing($expectedRoles, $user->getRoles());
        self::assertSame($label, $user->getPrimaryRoleLabel());
        self::assertSame($isAdmin, $user->isAdmin());
    }

    public static function roleProvider(): iterable
    {
        yield 'çalışan' => [User::ROLE_USER, [User::ROLE_USER], 'Çalışan', false];
        yield 'depo' => [User::ROLE_DEPO, [User::ROLE_DEPO, User::ROLE_USER], 'Depo sorumlusu', false];
        yield 'yönetici' => [User::ROLE_ADMIN, [User::ROLE_ADMIN, User::ROLE_USER], 'Yönetici', true];
    }

    public function testChangingPrimaryRoleReplacesPreviousRole(): void
    {
        $user = (new User())->setPrimaryRole(User::ROLE_ADMIN)->setPrimaryRole(User::ROLE_DEPO);

        self::assertNotContains(User::ROLE_ADMIN, $user->getRoles());
        self::assertSame(User::ROLE_DEPO, $user->getPrimaryRole());
    }

    public function testPrimaryRolePrefersHighestWhenSeveralStored(): void
    {
        $user = (new User())->setRoles([User::ROLE_DEPO, User::ROLE_ADMIN]);

        self::assertSame(User::ROLE_ADMIN, $user->getPrimaryRole());
    }

    public function testSetRolesRemovesDuplicates(): void
    {
        $user = (new User())->setRoles([User::ROLE_DEPO, User::ROLE_DEPO]);

        self::assertSame([User::ROLE_DEPO, User::ROLE_USER], $user->getRoles());
    }

    public function testRoleChoicesCoverEveryRole(): void
    {
        self::assertEqualsCanonicalizing(
            [User::ROLE_USER, User::ROLE_DEPO, User::ROLE_ADMIN],
            array_values(User::ROLE_CHOICES),
        );
    }

    public function testSerializedUserDoesNotContainPasswordHash(): void
    {
        $hash = '$2y$13$abcdefghijklmnopqrstuuMZ4FJ6Z3XhVv7K0m1nVJ5uB1t7lG6Qe';
        $user = (new User())->setUsername('usta')->setPassword($hash);

        $serialized = serialize($user);

        self::assertStringNotContainsString($hash, $serialized);
        self::assertSame($hash, $user->getPassword(), 'Serileştirme nesnenin kendisini değiştirmemeli');
    }

    public function testDepartmentAndPhoneAreOptional(): void
    {
        $user = (new User())->setDepartment(Department::Machining)->setPhone('0555 000 00 00');
        self::assertSame(Department::Machining, $user->getDepartment());

        $user->setDepartment(null)->setPhone(null);
        self::assertNull($user->getDepartment());
        self::assertNull($user->getPhone());
    }
}
