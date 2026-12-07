<?php

namespace App\Tests\Functional\Collaboration;

use App\Entity\Comment;
use App\Entity\Notification;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;

/** Görev / alt görev yorumları: yazma, düzenleme, silme, yetki ve @anma bildirimi. */
final class CommentTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private User $other;
    private Task $task;
    private SubTask $subTask;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->other = $this->makeUser('kalfa');
        $this->makeUser('emekli', User::ROLE_USER, false);
        $this->task = $this->makeTask($this->makeProject($this->admin));
        $this->subTask = $this->makeSubTask($this->task, $this->worker, 'Kaynak');
    }

    private function taskUrl(): string { return '/gorevler/'.$this->task->getId(); }
    private function subTaskUrl(): string { return '/alt-gorevler/'.$this->subTask->getId(); }

    private function comment(string $pageUrl, string $body): void
    {
        $crawler = $this->client->request('GET', $pageUrl);
        $this->client->submit($crawler->filter('#yorumlar form#yorum-yaz')->form(['body' => $body]));
    }

    /** @return list<Comment> */
    private function comments(): array
    {
        $this->em->clear();

        return $this->em->getRepository(Comment::class)->findBy([], ['id' => 'ASC']);
    }

    /** @return list<Notification> */
    private function notifications(): array
    {
        $this->em->clear();

        return $this->em->getRepository(Notification::class)->findBy([], ['id' => 'ASC']);
    }

    private function editForm(Comment $c): \Symfony\Component\DomCrawler\Form
    {
        $crawler = $this->client->request('GET', '/yorumlar/'.$c->getId().'/duzenle');
        self::assertResponseIsSuccessful();

        return $crawler->filter('form#yorum-duzenle-'.$c->getId())->form();
    }

    public function testWorkerCommentsOnTaskAndSubTask(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->taskUrl(), "Çizim güncel mi?\nKontrol edelim.");
        $id = $this->comments()[0]->getId();
        self::assertResponseRedirects($this->taskUrl().'#yorum-'.$id);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#yorum-'.$id, 'Çizim güncel mi?');
        self::assertSelectorTextContains('#yorum-'.$id, 'Usta Test');
        self::assertSame(1, $this->client->getCrawler()->filter('#yorum-'.$id.' br')->count());

        $this->comment($this->subTaskUrl(), 'Kaynak dikişi bitti.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#yorumlar', 'Kaynak dikişi bitti.');
        self::assertSelectorTextNotContains('#yorumlar', 'Çizim güncel mi?');

        $this->client->request('GET', $this->taskUrl());
        self::assertSelectorTextNotContains('#yorumlar', 'Kaynak dikişi bitti.');
        self::assertSame($this->subTask->getId(), $this->comments()[1]->getSubTask()?->getId());
    }

    public function testEmptyAndTooLongRejected(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->taskUrl(), '   ');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Yorum boş olamaz.');

        $this->comment($this->taskUrl(), str_repeat('a', 5001));
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'Yorum en fazla 5000 karakter olabilir.');
        self::assertCount(0, $this->comments());
    }

    public function testOwnerEditsShowsEdited(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->taskUrl(), 'İlk hali');
        $c = $this->comments()[0];

        $this->client->submit($this->editForm($c), ['body' => 'Düzeltilmiş hali']);
        self::assertResponseRedirects($this->taskUrl().'#yorum-'.$c->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('#yorum-'.$c->getId(), 'Düzeltilmiş hali');
        self::assertSelectorTextContains('#yorum-'.$c->getId(), 'düzenlendi');

        $this->client->submit($this->editForm($c), ['body' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form#yorum-duzenle-'.$c->getId(), 'Yorum boş olamaz.');
    }

    public function testAdminCanDeleteAnyComment(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->subTaskUrl(), 'Silinecek');
        $c = $this->comments()[0];

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->subTaskUrl());
        $this->client->submit($crawler->filter('form[action="/yorumlar/'.$c->getId().'/sil"]')->form());
        self::assertResponseRedirects($this->subTaskUrl().'#yorumlar');
        self::assertCount(0, $this->comments());
    }

    public function testWorkerCannotEditOrDeleteOthersComment(): void
    {
        $this->client->loginUser($this->admin);
        $this->comment($this->taskUrl(), 'Yöneticinin yorumu');
        $c = $this->comments()[0];

        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', $this->taskUrl());
        self::assertCount(0, $crawler->filter('a[href="/yorumlar/'.$c->getId().'/duzenle"]'));
        self::assertCount(0, $crawler->filter('form[action="/yorumlar/'.$c->getId().'/sil"]'));

        $this->client->request('GET', '/yorumlar/'.$c->getId().'/duzenle');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/yorumlar/'.$c->getId().'/duzenle', ['body' => 'hack']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/yorumlar/'.$c->getId().'/sil', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('Yöneticinin yorumu', $this->comments()[0]->getBody());
    }

    public function testBodyIsEscapedAndUnknownMentionsIgnored(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->taskUrl(), '<script>alert(1)</script> @kimseyok @emekli @kalfa bak https://ornek.com/a?b=1');
        $this->client->followRedirect();
        $c = $this->comments()[0];
        $item = $this->client->getCrawler()->filter('#yorum-'.$c->getId());

        self::assertCount(0, $item->filter('script'));
        self::assertStringContainsString('<script>alert(1)</script>', $item->text());
        self::assertSame('Kalfa Test', $item->filter('.mention')->text());
        self::assertCount(1, $item->filter('.mention'));
        self::assertStringContainsString('@kimseyok', $item->text());
        self::assertSame('https://ornek.com/a?b=1', $item->filter('a[rel~="noopener"]')->attr('href'));

        $n = $this->notifications();
        self::assertCount(1, $n);
        self::assertSame($this->other->getId(), $n[0]->getRecipient()->getId());
    }

    public function testMentionCreatesNotificationButNotForSelf(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->subTaskUrl(), '@usta @patron @Kalfa ölçüleri kontrol edin @patron');

        $n = $this->notifications();
        self::assertCount(2, $n);
        self::assertSame([$this->admin->getId(), $this->other->getId()], array_map(fn (Notification $x) => $x->getRecipient()->getId(), $n));
        self::assertSame($this->worker->getId(), $n[0]->getActor()?->getId());
        self::assertSame(Notification::TYPE_MENTION, $n[0]->getType());
        self::assertFalse($n[0]->isRead());
    }

    public function testEditNotifiesOnlyNewlyMentioned(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->taskUrl(), '@patron bakar mısın');
        $c = $this->comments()[0];

        $this->client->submit($this->editForm($c), ['body' => '@patron ve @kalfa bakar mısınız']);
        $n = $this->notifications();
        self::assertCount(2, $n);
        self::assertSame($this->other->getId(), $n[1]->getRecipient()->getId());

        // Anma çıkarılınca bildirim kalır; tekrar eklenince yeni bildirim gitmez.
        $this->client->submit($this->editForm($c), ['body' => 'vazgeçtim']);
        $this->client->submit($this->editForm($c), ['body' => '@kalfa tekrar']);
        self::assertCount(2, $this->notifications());
    }

    public function testLineBreaksCountAsOneCharacterLikeTheBrowser(): void
    {
        // Tarayıcı maxlength satır sonunu 1 sayar ama CRLF (2) gönderir: 4980 harf + 20 satır sonu = 5000.
        $this->client->loginUser($this->worker);
        $this->comment($this->taskUrl(), str_repeat(str_repeat('a', 249)."\r\n", 20));

        self::assertCount(1, $this->comments());
        self::assertStringNotContainsString("\r", $this->comments()[0]->getBody());
    }

    public function testAdminEditMentionsAreAttributedToTheAdmin(): void
    {
        $this->client->loginUser($this->worker);
        $this->comment($this->taskUrl(), 'Kaynak bitti');
        $c = $this->comments()[0];

        $this->client->loginUser($this->admin);
        $this->client->submit($this->editForm($c), ['body' => 'Kaynak bitti @kalfa @patron']);

        $n = $this->notifications();
        self::assertCount(1, $n, 'yönetici kendini anınca bildirim almaz');
        self::assertSame($this->other->getId(), $n[0]->getRecipient()->getId());
        self::assertSame($this->admin->getId(), $n[0]->getActor()?->getId());
    }

    public function testCommentFormCarriesActiveUsersForMentions(): void
    {
        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', $this->taskUrl());

        $users = json_decode((string) $crawler->filter('#yorum-yaz [data-controller~="mention"]')->attr('data-mention-users-value'), true);
        $names = array_column($users, 'u');
        sort($names);
        self::assertSame(['kalfa', 'patron', 'usta'], $names);
        self::assertContains(['u' => 'kalfa', 'n' => 'Kalfa Test'], $users);
    }
}
