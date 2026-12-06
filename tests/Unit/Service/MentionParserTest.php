<?php

namespace App\Tests\Unit\Service;

use App\Service\MentionParser;
use PHPUnit\Framework\TestCase;

final class MentionParserTest extends TestCase
{
    public function testParsesUsernamesCaseInsensitiveUnique(): void
    {
        self::assertSame(
            ['ali', 'mehmet.k', 'usta_1'],
            MentionParser::usernames("@Ali şuna bak, @mehmet.k ve @usta_1.\n@ALI tekrar"),
        );
    }

    public function testIgnoresEmailLikeText(): void
    {
        self::assertSame([], MentionParser::usernames('ali@firma.com adresine yaz, x@y'));
        self::assertSame(['veli'], MentionParser::usernames('(@veli) bakar mısın?'));
    }

    public function testTrailingSentencePunctuationIsNotPartOfName(): void
    {
        self::assertSame(['ayse'], MentionParser::usernames('Teşekkürler @ayse.'));
        self::assertSame(['ayse'], MentionParser::usernames('Tamam @ayse...'));
    }

    public function testBareAtSignIsNotAMention(): void
    {
        self::assertSame([], MentionParser::usernames('@ yalnız, @@, e-posta @'));
    }
}
