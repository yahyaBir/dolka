<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Attachment;
use App\Entity\Comment;
use App\Entity\Notification;
use App\Entity\Project;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class CollaborationModelTest extends TestCase
{
    private User $author;
    private User $other;
    private Task $task;

    protected function setUp(): void
    {
        $this->author = (new User())->setUsername('ali')->setFullName('Ali');
        $this->other = (new User())->setUsername('veli')->setFullName('Veli');
        $this->task = new Task(new Project($this->author), $this->author);
    }

    public function testCommentEditSetsEditedAt(): void
    {
        $c = new Comment($this->task, null, $this->author, '  İlk  ', new \DateTimeImmutable('2026-12-06 10:00'));
        self::assertSame('İlk', $c->getBody());
        self::assertNull($c->getEditedAt());

        $at = new \DateTimeImmutable('2026-12-06 11:00');
        $c->edit('Düzeltildi', $at);
        self::assertSame('Düzeltildi', $c->getBody());
        self::assertSame($at, $c->getEditedAt());
    }

    public function testOwnership(): void
    {
        $sub = new SubTask($this->task);
        $c = new Comment($this->task, $sub, $this->author, 'x', new \DateTimeImmutable());
        $a = new Attachment($this->task, $sub, $this->author, 'cizim.pdf', '2026/12/a.pdf', 'application/pdf', 1024, new \DateTimeImmutable());

        self::assertTrue($c->isOwnedBy($this->author));
        self::assertFalse($c->isOwnedBy($this->other));
        self::assertTrue($a->isOwnedBy($this->author));
        self::assertFalse($a->isOwnedBy($this->other));
        self::assertSame($sub, $c->getSubTask());
    }

    public function testAttachmentInlineOnlyForPdfAndImages(): void
    {
        $make = fn (string $mime) => new Attachment($this->task, null, $this->author, 'f', 'p', $mime, 1, new \DateTimeImmutable());

        self::assertTrue($make('application/pdf')->isInline());
        self::assertTrue($make('image/png')->isInline());
        self::assertTrue($make('image/jpeg')->isInline());
        self::assertFalse($make('application/vnd.openxmlformats-officedocument.wordprocessingml.document')->isInline());
        self::assertFalse($make('text/csv')->isInline());
    }

    public function testNotificationMarkRead(): void
    {
        $c = new Comment($this->task, null, $this->author, '@veli bak', new \DateTimeImmutable());
        $n = new Notification($this->other, $this->author, Notification::TYPE_MENTION, $c, new \DateTimeImmutable());
        self::assertFalse($n->isRead());

        $n->markRead(new \DateTimeImmutable());
        self::assertTrue($n->isRead());
        self::assertSame($this->other, $n->getRecipient());
        self::assertSame($c, $n->getComment());
    }
}
