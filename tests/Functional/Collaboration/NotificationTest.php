<?php

namespace App\Tests\Functional\Collaboration;

use App\Entity\Comment;
use App\Entity\Notification;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Service\CommentService;
use App\Tests\Support\DatabaseTestCase;

/** Uygulama içi bildirimler: zil sayısı, liste, açınca okundu + yoruma gitme, tümünü okundu yap. */
final class NotificationTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private Task $task;
    private SubTask $subTask;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->task = $this->makeTask($this->makeProject($this->admin));
        $this->subTask = $this->makeSubTask($this->task, $this->worker, 'Kaynak');
    }

    private function say(User $author, string $body, ?SubTask $subTask = null): Comment
    {
        return static::getContainer()->get(CommentService::class)->add($this->task, $subTask, $author, $body);
    }

    /** @return list<Notification> */
    private function notificationsOf(User $user): array
    {
        $this->em->clear();

        return $this->em->getRepository(Notification::class)->findBy(['recipient' => $user->getId()], ['id' => 'ASC']);
    }

    public function testBellShowsUnreadCount(): void
    {
        $this->say($this->admin, '@usta çizime bak');
        $this->say($this->admin, '@usta ölçüler', $this->subTask);

        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/');
        self::assertSame('2', trim($crawler->filter('#sidebar [data-unread-badge]')->text()));
        self::assertSame('2', trim($crawler->filter('header [data-unread-badge]')->text()));
        self::assertSame('/bildirimler', $crawler->filter('header a[aria-label^="Bildirimler"]')->attr('href'));

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/');
        self::assertStringContainsString('hidden', (string) $crawler->filter('#sidebar [data-unread-badge]')->attr('class'));
    }

    public function testListShowsWhoMentionedWhere(): void
    {
        $this->say($this->admin, '@usta kaynak dikişini fotoğrafla lütfen', $this->subTask);

        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/bildirimler');
        self::assertResponseIsSuccessful();
        $item = $crawler->filter('[data-test="notification"]');
        self::assertCount(1, $item);
        self::assertStringContainsString('Patron Test seni andı', $item->text());
        self::assertStringContainsString($this->task->getKey(), $item->text());
        self::assertStringContainsString('Kaynak', $item->text());
        self::assertStringContainsString('kaynak dikişini fotoğrafla', $item->text());
        self::assertSame('true', $item->attr('data-unread'));
    }

    public function testOpenMarksReadAndRedirectsToComment(): void
    {
        $c = $this->say($this->admin, '@usta bak', $this->subTask);
        $n = $this->notificationsOf($this->worker)[0];

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/bildirimler/'.$n->getId());
        self::assertResponseRedirects('/alt-gorevler/'.$this->subTask->getId().'#yorum-'.$c->getId());
        self::assertTrue($this->notificationsOf($this->worker)[0]->isRead());

        $crawler = $this->client->request('GET', '/');
        self::assertStringContainsString('hidden', (string) $crawler->filter('#sidebar [data-unread-badge]')->attr('class'));
    }

    public function testReadAllClearsCount(): void
    {
        $this->say($this->admin, '@usta bir');
        $this->say($this->admin, '@usta iki');

        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', '/bildirimler');
        $this->client->submit($crawler->selectButton('Tümünü okundu yap')->form());
        self::assertResponseRedirects('/bildirimler');

        self::assertCount(0, array_filter($this->notificationsOf($this->worker), fn (Notification $n) => !$n->isRead()));
        $this->client->request('GET', '/bildirimler/sayi');
        self::assertSame(['unread' => 0], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testCannotOpenSomeoneElsesNotification(): void
    {
        $this->say($this->admin, '@usta bak');
        $n = $this->notificationsOf($this->worker)[0];

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/bildirimler/'.$n->getId());
        self::assertResponseStatusCodeSame(404);
        self::assertFalse($this->notificationsOf($this->worker)[0]->isRead());
    }

    public function testDeletingCommentRemovesItsNotifications(): void
    {
        $c = $this->say($this->admin, '@usta bak');

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/gorevler/'.$this->task->getId());
        $this->client->submit($crawler->filter('form[action="/yorumlar/'.$c->getId().'/sil"]')->form());

        self::assertCount(0, $this->notificationsOf($this->worker));
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/bildirimler/sayi');
        self::assertSame(['unread' => 0], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testUnreadCountEndpoint(): void
    {
        $this->say($this->admin, '@usta bak');

        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/bildirimler/sayi');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');
        self::assertSame(['unread' => 1], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function testExpiredSessionCountPollDoesNotBecomeTheLoginTarget(): void
    {
        // unread_controller.js bu başlığı gönderir; göndermezse girişten sonra kullanıcı çıplak JSON'a düşer.
        $this->client->request('GET', '/bildirimler/sayi', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        $this->client->request('GET', '/giris');
        $this->client->submitForm('Giriş yap', ['_username' => 'usta', '_password' => self::PASSWORD]);
        self::assertResponseRedirects('/');
    }

    public function testUnreadPollerSendsTheAjaxHeader(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__, 3).'/assets/controllers/unread_controller.js');
        self::assertStringContainsString("'X-Requested-With': 'XMLHttpRequest'", $js);
    }
}
