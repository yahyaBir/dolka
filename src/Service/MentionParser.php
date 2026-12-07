<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;

/**
 * Yorumdaki `@kullaniciadi` anmalarını bulur. Kullanıcı adı kuralı User ile aynı: [a-z0-9._-].
 * `@` hemen öncesinde harf/rakam varsa (ör. e-posta adresi) anma sayılmaz; sondaki cümle noktası ada katılmaz.
 */
final class MentionParser
{
    public const PATTERN = '/(?<![\p{L}\p{N}._@-])@([a-z0-9._-]+)/iu';

    public function __construct(private readonly UserRepository $users)
    {
    }

    /** @return list<string> küçük harf, tekil, metindeki sırayla */
    public static function usernames(string $body): array
    {
        if (!preg_match_all(self::PATTERN, $body, $m)) {
            return [];
        }

        $names = [];
        foreach ($m[1] as $raw) {
            $name = rtrim(strtolower($raw), '.');
            if ('' !== $name && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /** @return list<User> metinde anılan aktif kullanıcılar (metindeki sırayla) */
    public function resolve(string $body): array
    {
        $names = self::usernames($body);
        if ([] === $names) {
            return [];
        }

        $found = [];
        foreach ($this->users->findBy(['username' => $names, 'active' => true]) as $user) {
            $found[$user->getUsername()] = $user;
        }

        return array_values(array_filter(array_map(static fn (string $n) => $found[$n] ?? null, $names)));
    }
}
