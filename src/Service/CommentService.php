<?php

namespace App\Service;

use App\Entity\Comment;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Yorum yazma / düzenleme / silme. Gövde kuralları burada; anılan kişilere bildirim NotificationService ile.
 * Yetki (kendi yorumu ya da yönetici) controller'da kontrol edilir.
 */
final class CommentService
{
    public const MAX_LENGTH = 5000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MentionParser $mentions,
        private readonly NotificationService $notifications,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Satır sonlarını tek karaktere (\n) indirip kırpar: tarayıcı maxlength'i böyle sayar ama CRLF gönderir. */
    public static function normalize(string $body): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $body));
    }

    /** Gövde kurala uyuyorsa null, uymuyorsa Türkçe hata. */
    public static function validate(string $body): ?string
    {
        $body = self::normalize($body);
        if ('' === $body) {
            return 'Yorum boş olamaz.';
        }
        if (mb_strlen($body) > self::MAX_LENGTH) {
            return sprintf('Yorum en fazla %d karakter olabilir.', self::MAX_LENGTH);
        }

        return null;
    }

    public function add(Task $task, ?SubTask $subTask, User $author, string $body): Comment
    {
        $this->assertValid($body);
        $comment = new Comment($task, $subTask, $author, self::normalize($body), $this->clock->now());
        $this->em->persist($comment);
        $this->notifications->mentioned($comment, $this->mentions->resolve($comment->getBody()), $author);
        $this->em->flush();

        return $comment;
    }

    /** $editor: düzenleyen kişi (yazar ya da yönetici); yeni anmaların bildirimi onun adına gider. */
    public function edit(Comment $comment, string $body, User $editor): void
    {
        $this->assertValid($body);
        $comment->edit(self::normalize($body), $this->clock->now());
        $this->notifications->mentioned($comment, $this->mentions->resolve($comment->getBody()), $editor);
        $this->em->flush();
    }

    /** Bildirimleri veritabanında CASCADE ile silinir. */
    public function delete(Comment $comment): void
    {
        $this->em->remove($comment);
        $this->em->flush();
    }

    private function assertValid(string $body): void
    {
        if (null !== $error = self::validate($body)) {
            throw new \InvalidArgumentException($error);
        }
    }
}
