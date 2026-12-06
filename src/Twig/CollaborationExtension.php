<?php

namespace App\Twig;

use App\Entity\User;
use App\Repository\NotificationRepository;
use App\Repository\UserRepository;
use App\Service\MentionParser;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** Yorum, dosya eki ve bildirim ekranları için Twig yardımcıları. */
final class CollaborationExtension
{
    private const LINK = '(https?:\/\/[^\s<>"\']+)';

    /** @var array<string, User>|null kullanıcı adı => aktif kullanıcı (istek boyunca bir kez yüklenir) */
    private ?array $activeUsers = null;

    public function __construct(
        private readonly UserRepository $users,
        private readonly NotificationRepository $notifications,
        private readonly Security $security,
    ) {
    }

    /** Giriş yapmış kişinin okunmamış bildirim sayısı (zil rozeti). */
    #[AsTwigFunction('unread_notifications')]
    public function unreadNotifications(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->notifications->countUnread($user) : 0;
    }

    /** {{ attachment.size|file_size }} → "820 B", "14 KB", "2,4 MB" */
    #[AsTwigFilter('file_size')]
    public function fileSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024).' KB';
        }

        return number_format($bytes / 1024 / 1024, 1, ',', '.').' MB';
    }

    /**
     * Yorum gövdesini güvenli HTML'e çevirir: her şey kaçırılır; http(s) bağlantıları tıklanabilir,
     * aktif kullanıcı anmaları adıyla vurgulanır, satır sonları korunur.
     */
    #[AsTwigFilter('comment_body', isSafe: ['html'])]
    public function commentBody(string $body): string
    {
        $pattern = '/'.self::LINK.'|'.substr(MentionParser::PATTERN, 1, strrpos(MentionParser::PATTERN, '/') - 1).'/iu';
        preg_match_all($pattern, $body, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $html = '';
        $pos = 0;
        foreach ($matches as $m) {
            [$text, $offset] = $m[0];
            $html .= $this->text(substr($body, $pos, $offset - $pos));
            $pos = $offset + strlen($text);

            if ('' !== ($m[1][0] ?? '')) {
                $url = rtrim($text, '.,;:!?)');
                $html .= sprintf('<a href="%1$s" target="_blank" rel="noopener noreferrer" class="text-brand underline break-all">%1$s</a>', $this->e($url));
                $html .= $this->text(substr($text, strlen($url)));
                continue;
            }

            $name = rtrim(strtolower($m[2][0]), '.');
            $user = $this->activeUsers()[$name] ?? null;
            if (null === $user) {
                $html .= $this->text($text);
                continue;
            }
            $html .= sprintf('<span class="mention" title="@%s">%s</span>', $this->e($user->getUsername()), $this->e($user->getFullName()));
            $html .= $this->text(substr($text, 1 + strlen($name)));
        }

        return $html.$this->text(substr($body, $pos));
    }

    /**
     * `@` açılır listesi için aktif kullanıcılar: [{u: kullanıcı adı, n: ad soyad}], ada göre sıralı.
     *
     * @return list<array{u: string, n: string}>
     */
    #[AsTwigFunction('mention_users')]
    public function mentionUsers(): array
    {
        $list = array_map(static fn (User $u) => ['u' => $u->getUsername(), 'n' => $u->getFullName()], array_values($this->activeUsers()));
        usort($list, static fn (array $a, array $b) => strcmp($a['n'], $b['n']));

        return $list;
    }

    /** @return array<string, User> */
    private function activeUsers(): array
    {
        if (null === $this->activeUsers) {
            $this->activeUsers = [];
            foreach ($this->users->findBy(['active' => true]) as $user) {
                $this->activeUsers[$user->getUsername()] = $user;
            }
        }

        return $this->activeUsers;
    }

    private function text(string $text): string
    {
        return nl2br($this->e($text), false);
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
