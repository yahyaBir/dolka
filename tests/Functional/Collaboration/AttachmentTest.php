<?php

namespace App\Tests\Functional\Collaboration;

use App\Entity\Attachment;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Service\AttachmentStorage;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Görev / alt görev dosya ekleri: yükleme, görüntüleme/indirme, silme ve kurallar. */
final class AttachmentTest extends DatabaseTestCase
{
    private const FILES = __DIR__.'/../../Fixtures/files/';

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

    protected function tearDown(): void
    {
        // Test yüklemelerini temizle (var/test-uploads).
        (new \Symfony\Component\Filesystem\Filesystem())->remove((string) static::getContainer()->getParameter('app.upload_dir'));
        parent::tearDown();
    }

    /** Fikstürün geçici kopyası (yükleme dosyayı taşır). */
    private function file(string $fixture, ?string $as = null): UploadedFile
    {
        $copy = sys_get_temp_dir().'/'.bin2hex(random_bytes(6)).'-'.$fixture;
        copy(self::FILES.$fixture, $copy);

        return new UploadedFile($copy, $as ?? $fixture, null, null, true);
    }

    private function token(string $pageUrl): string
    {
        return (string) $this->client->request('GET', $pageUrl)->filter('#dosyalar input[name="_token"]')->attr('value');
    }

    /** @param list<UploadedFile> $files */
    private function upload(string $pageUrl, string $uploadUrl, array $files): void
    {
        $this->client->request('POST', $uploadUrl, ['_token' => $this->token($pageUrl)], ['files' => $files]);
    }

    private function taskUrl(): string { return '/gorevler/'.$this->task->getId(); }
    private function subTaskUrl(): string { return '/alt-gorevler/'.$this->subTask->getId(); }

    /** @return list<Attachment> */
    private function attachments(): array
    {
        $this->em->clear();

        return $this->em->getRepository(Attachment::class)->findBy([], ['id' => 'ASC']);
    }

    public function testUploadPdfToTaskAndDownloadInline(): void
    {
        $this->client->loginUser($this->worker);
        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', [$this->file('cizim.pdf', 'Şasi çizimi.pdf')]);

        self::assertResponseRedirects($this->taskUrl().'#dosyalar');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#dosyalar', 'Şasi çizimi.pdf');
        self::assertSelectorTextContains('#dosyalar', 'Usta Test');

        $a = $this->attachments()[0];
        self::assertNull($a->getSubTask());
        self::assertFileExists(static::getContainer()->getParameter('app.upload_dir').'/'.$a->getStoredPath());

        $this->client->request('GET', '/ekler/'.$a->getId());
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('inline;', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
    }

    public function testUploadToSubTaskShowsOnlyThere(): void
    {
        $this->client->loginUser($this->worker);
        $this->upload($this->subTaskUrl(), $this->subTaskUrl().'/ekler', [$this->file('foto.png', 'kaynak-dikisi.png'), $this->file('liste.csv')]);

        self::assertResponseRedirects($this->subTaskUrl().'#dosyalar');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#dosyalar', 'kaynak-dikisi.png');
        self::assertSelectorTextContains('#dosyalar', 'liste.csv');
        self::assertCount(2, $this->attachments());
        self::assertSame($this->subTask->getId(), $this->attachments()[0]->getSubTask()?->getId());

        $this->client->request('GET', $this->taskUrl());
        self::assertSelectorTextNotContains('#dosyalar', 'kaynak-dikisi.png');
    }

    public function testWordFileDownloadsAsAttachment(): void
    {
        $this->client->loginUser($this->admin);
        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', [$this->file('teklif.docx', 'Teklif v2.docx')]);
        $this->client->request('GET', '/ekler/'.$this->attachments()[0]->getId());

        self::assertResponseIsSuccessful();
        $disposition = (string) $this->client->getResponse()->headers->get('Content-Disposition');
        self::assertStringStartsWith('attachment;', $disposition);
        self::assertStringContainsString('Teklif v2.docx', rawurldecode($disposition));
    }

    public function testDisallowedOrFakeFilesAreRejected(): void
    {
        $this->client->loginUser($this->worker);
        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', [$this->file('cizim.pdf', 'kurulum.exe')]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'bu dosya türüne izin verilmiyor');

        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', [$this->file('sahte.pdf')]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'uyuşmuyor');
        self::assertCount(0, $this->attachments());
    }

    public function testAnonymousCannotDownload(): void
    {
        $this->client->loginUser($this->worker);
        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', [$this->file('cizim.pdf')]);
        $id = $this->attachments()[0]->getId();

        $this->client->request('GET', '/cikis');
        $this->client->request('GET', '/ekler/'.$id);
        self::assertResponseRedirects('/giris');
    }

    public function testOwnerAndAdminCanDelete(): void
    {
        $this->client->loginUser($this->worker);
        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', [$this->file('cizim.pdf'), $this->file('foto.png')]);
        [$first, $second] = $this->attachments();
        $dir = static::getContainer()->getParameter('app.upload_dir');
        $firstPath = $dir.'/'.$first->getStoredPath();

        $crawler = $this->client->request('GET', $this->taskUrl());
        $this->client->submit($crawler->filter('#dosyalar form[action="/ekler/'.$first->getId().'/sil"]')->form());
        self::assertResponseRedirects($this->taskUrl().'#dosyalar');
        self::assertFileDoesNotExist($firstPath);

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->taskUrl());
        $this->client->submit($crawler->filter('#dosyalar form[action="/ekler/'.$second->getId().'/sil"]')->form());
        self::assertCount(0, $this->attachments());
    }

    public function testWorkerCannotDeleteOthersFile(): void
    {
        $this->client->loginUser($this->admin);
        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', [$this->file('cizim.pdf')]);
        $id = $this->attachments()[0]->getId();

        $this->client->loginUser($this->worker);
        $crawler = $this->client->request('GET', $this->taskUrl());
        self::assertCount(0, $crawler->filter('#dosyalar form[action="/ekler/'.$id.'/sil"]'));
        $this->client->request('POST', '/ekler/'.$id.'/sil', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->attachments());
    }

    public function testOversizedPostShowsTooLargeMessage(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', $this->taskUrl());
        // post_max_size aşılınca PHP gövdeyi atar: ne alan ne dosya gelir, yalnızca Content-Length büyüktür.
        $this->client->request('POST', $this->taskUrl().'/ekler', [], [], ['CONTENT_LENGTH' => (string) (300 * 1024 * 1024)]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="status"]', AttachmentStorage::TOO_LARGE);
    }

    public function testTooManyFilesRejected(): void
    {
        $this->client->loginUser($this->worker);
        $files = [];
        for ($i = 0; $i <= AttachmentStorage::MAX_FILES; ++$i) {
            $files[] = $this->file('liste.csv', "liste-$i.csv");
        }
        $this->upload($this->taskUrl(), $this->taskUrl().'/ekler', $files);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="status"]', 'en çok 10 dosya');
        self::assertCount(0, $this->attachments());
    }
}
