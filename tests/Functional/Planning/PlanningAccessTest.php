<?php

namespace App\Tests\Functional\Planning;

use App\Entity\User;
use App\Tests\Support\DatabaseTestCase;

/** Planlama ekranlarına erişim: herkes görür, yalnızca yönetici ekler/düzenler. */
final class PlanningAccessTest extends DatabaseTestCase
{
    /** @return array{view: list<string>, manage: list<string>} */
    private function seedUrls(): array
    {
        $admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $project = $this->makeProject($admin);
        $task = $this->makeTask($project);
        $sub = $this->makeSubTask($task);
        $code = $project->getCode();

        return [
            'view' => ['/projeler', '/projeler/'.$code, '/gorevler/'.$task->getId(), '/alt-gorevler/'.$sub->getId()],
            'manage' => [
                '/projeler/yeni',
                '/projeler/'.$code.'/duzenle',
                '/projeler/'.$code.'/gorevler/yeni',
                '/gorevler/'.$task->getId().'/duzenle',
                '/gorevler/'.$task->getId().'/alt-gorevler/yeni',
                '/alt-gorevler/'.$sub->getId().'/duzenle',
            ],
        ];
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $urls = $this->seedUrls();
        foreach ([...$urls['view'], ...$urls['manage']] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/giris', null, $url);
        }
    }

    public function testWorkerCanViewButNotManage(): void
    {
        $urls = $this->seedUrls();
        $this->client->loginUser($this->makeUser('usta'));

        foreach ($urls['view'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
        foreach ($urls['manage'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testWorkerCannotPostToManagementForms(): void
    {
        $urls = $this->seedUrls();
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('POST', '/projeler/yeni', ['project' => ['name' => 'Sızma']]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testDepoRoleCanView(): void
    {
        $urls = $this->seedUrls();
        $this->client->loginUser($this->makeUser('depocu', User::ROLE_DEPO));
        foreach ($urls['view'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testAdminButtonsHiddenFromWorker(): void
    {
        $urls = $this->seedUrls();
        $this->client->loginUser($this->makeUser('usta'));

        $this->client->request('GET', '/projeler');
        self::assertSelectorTextNotContains('main', 'Proje ekle');

        // Düğmeler hedef adresleriyle aranır: etkinlik listesindeki "Görev eklendi" gibi cümleler karışmasın.
        $this->client->request('GET', $urls['view'][1]);
        self::assertSelectorNotExists('main a[href$="/gorevler/yeni"]');
        self::assertSelectorNotExists('main a[href$="/alt-gorevler/yeni"]');
        self::assertSelectorNotExists('main a[href$="/duzenle"]');
        self::assertSelectorTextNotContains('main', 'Düzenle');
    }

    public function testUnknownProjectCodeReturns404(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/projeler/PRJ-2026-999');
        self::assertResponseStatusCodeSame(404);
    }
}
