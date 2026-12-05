<?php

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class UserCheckerTest extends TestCase
{
    public function testActiveUserPasses(): void
    {
        (new UserChecker())->checkPreAuth(new User());
        $this->addToAssertionCount(1);
    }

    public function testInactiveUserIsRejectedWithReadableMessage(): void
    {
        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('Bu hesap pasif');

        (new UserChecker())->checkPreAuth((new User())->setActive(false));
    }

    public function testOtherUserTypesAreIgnored(): void
    {
        (new UserChecker())->checkPreAuth(new InMemoryUser('x', 'y'));
        $this->addToAssertionCount(1);
    }
}
