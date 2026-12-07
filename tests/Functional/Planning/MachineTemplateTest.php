<?php

namespace App\Tests\Functional\Planning;

use App\Entity\MachineType;
use App\Entity\Project;
use App\Entity\StockItem;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\TaskMaterial;
use App\Entity\User;
use App\Enum\Department;
use App\Enum\Priority;
use App\Enum\WorkStatus;
use App\Tests\Support\DatabaseTestCase;

/** Makine tipi şablonu: bir projeyi şablon olarak kaydet, aynı tipte yeni projeyi şablondan kur. */
final class MachineTemplateTest extends DatabaseTestCase
{
    private User $admin;
    private User $worker;
    private MachineType $type;
    private Project $source;
    private StockItem $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('patron', User::ROLE_ADMIN);
        $this->worker = $this->makeUser('usta');
        $this->type = $this->makeMachineType('Rotary Line');

        $this->source = $this->makeProject($this->admin, 'İlk rotary');
        $this->source->setMachineType($this->type);
        $chassis = $this->makeTask($this->source, 'Şasi')->setPriority(Priority::High)->setDescription('Kaynaklı şasi');
        $cut = $this->makeSubTask($chassis, $this->worker, 'Kesim', WorkStatus::Done);
        $cut->setDepartment(Department::Welding)->setEstimatedHours(3.5);
        $this->makeSubTask($chassis, null, 'İptal edilen iş', WorkStatus::Cancelled);
        $electric = $this->makeTask($this->source, 'Pano');
        $this->makeSubTask($electric, null, 'Kablolama');
        $this->em->flush();

        $this->sheet = $this->makeStockItem($this->makeCategory(), 'DKP sac', '100');
        $this->makeMaterial($cut, $this->sheet, '4');
    }

    private function saveSourceAsTemplate(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/projeler/'.$this->source->getCode().'/sablon');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Şablon olarak kaydet');
    }

    private function createProject(string $name, bool $fromTemplate = true): Project
    {
        $this->client->request('GET', '/projeler/yeni');
        $form = $this->client->getCrawler()->selectButton('Projeyi oluştur')->form([
            'project[name]' => $name,
            'project[machineType]' => (string) $this->type->getId(),
        ]);
        if (!$fromTemplate) {
            $form['project[fromTemplate]']->untick();
        }
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->em->clear();

        return $this->em->getRepository(Project::class)->findOneBy(['name' => $name]);
    }

    /** @return list<Task> */
    private function tasksOf(Project $project): array
    {
        return $this->em->getRepository(Task::class)->findBy(['project' => $project], ['number' => 'ASC']);
    }

    public function testSaveProjectAsTemplate(): void
    {
        $this->saveSourceAsTemplate();
        self::assertResponseRedirects('/makine-tipleri/'.$this->type->getId().'/sablon');

        $type = $this->reload($this->type);
        $template = $type->getTemplate();
        self::assertSame(['Şasi', 'Pano'], array_column($template['tasks'], 'title'));
        self::assertSame('high', $template['tasks'][0]['priority']);
        self::assertSame(['Kesim'], array_column($template['tasks'][0]['subTasks'], 'title'), 'iptal edilenler alınmaz');
        self::assertSame('welding', $template['tasks'][0]['subTasks'][0]['department']);
        self::assertSame([['item' => $this->sheet->getId(), 'quantity' => '4.000', 'note' => null]], $template['tasks'][0]['subTasks'][0]['materials']);
        self::assertArrayNotHasKey('assignee', $template['tasks'][0]['subTasks'][0], 'kişiler şablona girmez');
        self::assertSame($this->source->getCode(), $type->getTemplateSource());

        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Şasi');
        self::assertSelectorTextContains('main', 'Kesim');
        self::assertSelectorTextContains('main', 'DKP sac');
    }

    public function testNewProjectIsBuiltFromTheTemplate(): void
    {
        $this->saveSourceAsTemplate();

        $project = $this->createProject('İkinci rotary');
        $tasks = $this->tasksOf($project);
        self::assertSame(['Şasi', 'Pano'], array_map(static fn (Task $t) => $t->getTitle(), $tasks));
        self::assertSame([1, 2], array_map(static fn (Task $t) => $t->getNumber(), $tasks));
        self::assertSame(Priority::High, $tasks[0]->getPriority());

        $subs = $this->em->getRepository(SubTask::class)->findBy(['task' => $tasks[0]]);
        self::assertCount(1, $subs);
        self::assertSame('Kesim', $subs[0]->getTitle());
        self::assertSame(WorkStatus::Todo, $subs[0]->getStatus());
        self::assertNull($subs[0]->getAssignee());
        self::assertSame(Department::Welding, $subs[0]->getDepartment());
        self::assertSame(3.5, $subs[0]->getEstimatedHours());

        $materials = $this->em->getRepository(TaskMaterial::class)->findBy(['subTask' => $subs[0]]);
        self::assertCount(1, $materials);
        self::assertSame($this->sheet->getId(), $materials[0]->getItem()->getId());
        self::assertSame('4.000', $materials[0]->getPlannedQuantity());

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '2 görev');
    }

    public function testTemplateCanBeSkipped(): void
    {
        $this->saveSourceAsTemplate();

        $project = $this->createProject('Boş rotary', fromTemplate: false);
        self::assertSame([], $this->tasksOf($project));
    }

    public function testInactiveMaterialIsLeftOut(): void
    {
        $this->saveSourceAsTemplate();
        $this->reload($this->sheet)->setActive(false);
        $this->em->flush();

        $project = $this->createProject('Malzemesiz rotary');
        self::assertCount(2, $this->tasksOf($project));
        self::assertSame([], $this->em->getRepository(TaskMaterial::class)->findBy(['task' => $this->tasksOf($project)[0]]));

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', '1 malzeme eklenemedi');
    }

    public function testTemplateCanBeRemoved(): void
    {
        $this->saveSourceAsTemplate();
        $this->client->followRedirect();
        $this->client->submitForm('Şablonu kaldır');

        self::assertNull($this->reload($this->type)->getTemplate());
        $this->client->request('GET', '/projeler/yeni');
        self::assertSelectorNotExists('input[name="project[fromTemplate]"]', 'şablonlu tip kalmadıysa seçenek görünmez');
    }

    public function testOnlyAdminsManageTemplates(): void
    {
        $this->client->loginUser($this->worker);
        $this->client->request('GET', '/projeler/'.$this->source->getCode().'/sablon');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/makine-tipleri/'.$this->type->getId().'/sablon');
        self::assertResponseStatusCodeSame(403);
    }
}
