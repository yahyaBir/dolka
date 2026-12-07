<?php

namespace App\Tests\Functional;

use App\Tests\Support\DatabaseTestCase;

/** /saglik: izleme servisleri için girişsiz durum adresi. */
final class HealthTest extends DatabaseTestCase
{
    public function testHealthIsPublicAndChecksTheDatabase(): void
    {
        $this->client->request('GET', '/saglik');

        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'ok'], json_decode((string) $this->client->getResponse()->getContent(), true));
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
    }

    public function testOtherPagesStillNeedLogin(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/giris');
    }
}
