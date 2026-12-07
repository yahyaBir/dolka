<?php

namespace App\Service;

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
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Makine tipi şablonları. capture(): projenin görev/alt görev/malzeme ağacını tipe kopyalar (iptal edilen alt görevler,
 * kişiler, tarihler ve statüler alınmaz). apply(): şablonu yeni projeye "Yapılacak" işler olarak kurar; pasif ya da
 * silinmiş stok kartlarının malzemeleri atlanır.
 */
final class ProjectTemplateService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function capture(Project $project, MachineType $type): void
    {
        $tasks = $project->getTasks()->toArray();
        usort($tasks, static fn (Task $a, Task $b) => $a->getNumber() <=> $b->getNumber());

        $template = ['tasks' => []];
        foreach ($tasks as $task) {
            $subTasks = array_filter($task->getSubTasks()->toArray(), static fn (SubTask $s) => WorkStatus::Cancelled !== $s->getStatus());
            usort($subTasks, static fn (SubTask $a, SubTask $b) => [$a->getPosition(), $a->getId()] <=> [$b->getPosition(), $b->getId()]);

            $template['tasks'][] = [
                'title' => $task->getTitle(),
                'description' => $task->getDescription(),
                'priority' => $task->getPriority()->value,
                'subTasks' => array_map(fn (SubTask $s) => [
                    'title' => $s->getTitle(),
                    'description' => $s->getDescription(),
                    'department' => $s->getDepartment()?->value,
                    'estimatedHours' => $s->getEstimatedHours(),
                    'materials' => array_values(array_map(static fn (TaskMaterial $m) => [
                        'item' => $m->getItem()->getId(),
                        'quantity' => $m->getPlannedQuantity(),
                        'note' => $m->getNote(),
                    ], array_filter($task->getMaterials()->toArray(), static fn (TaskMaterial $m) => $m->getSubTask() === $s))),
                ], array_values($subTasks)),
            ];
        }

        $type->setTemplate($template, $project->getCode(), $this->clock->now());
        $this->em->flush();
    }

    /**
     * Proje kaydedilmiş (id'si olan) olmalı: görev numaraları projeye göre verilir.
     *
     * @return array{tasks: int, subTasks: int, materials: int, skipped: int}
     */
    public function apply(Project $project, User $by): array
    {
        $template = $project->getMachineType()?->getTemplate();
        $result = ['tasks' => 0, 'subTasks' => 0, 'materials' => 0, 'skipped' => 0];
        if (null === $template) {
            return $result;
        }

        $now = $this->clock->now();
        $items = $this->activeItems($template);

        foreach ($template['tasks'] as $t) {
            $task = (new Task($project, $by))
                ->setTitle($t['title'])
                ->setDescription($t['description'])
                ->setPriority(Priority::tryFrom((string) $t['priority']) ?? Priority::Normal);
            $this->em->persist($task);
            ++$result['tasks'];

            foreach ($t['subTasks'] as $s) {
                // Kurucu alt görevi göreve ekler ve sıradaki konumu verir (şablondaki sıra korunur).
                $sub = (new SubTask($task))
                    ->setTitle($s['title'])
                    ->setDescription($s['description'])
                    ->setDepartment(null === $s['department'] ? null : Department::tryFrom($s['department']))
                    ->setEstimatedHours(null === $s['estimatedHours'] ? null : (float) $s['estimatedHours']);
                $this->em->persist($sub);
                ++$result['subTasks'];

                foreach ($s['materials'] as $m) {
                    $item = $items[$m['item']] ?? null;
                    if (null === $item) {
                        ++$result['skipped'];
                        continue;
                    }
                    $material = new TaskMaterial($task, $item, $sub, (string) $m['quantity'], $by, $now);
                    $material->setNote($m['note']);
                    $this->em->persist($material);
                    ++$result['materials'];
                }
            }
        }
        $this->em->flush();

        return $result;
    }

    /**
     * @param array{tasks: list<array<string, mixed>>} $template
     *
     * @return array<int, StockItem> şablonda geçen ve hâlâ aktif olan kartlar
     */
    private function activeItems(array $template): array
    {
        $ids = [];
        foreach ($template['tasks'] as $t) {
            foreach ($t['subTasks'] as $s) {
                foreach ($s['materials'] as $m) {
                    $ids[] = (int) $m['item'];
                }
            }
        }
        if ([] === $ids) {
            return [];
        }

        $items = [];
        foreach ($this->em->getRepository(StockItem::class)->findBy(['id' => array_unique($ids), 'active' => true]) as $item) {
            $items[$item->getId()] = $item;
        }

        return $items;
    }
}
