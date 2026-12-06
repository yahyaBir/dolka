<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\User;
use App\Enum\Department;
use App\Enum\WorkStatus;
use App\Repository\ProjectRepository;
use App\Repository\SubTaskRepository;
use App\Repository\UserRepository;
use App\Service\BoardBuilder;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Kanban panosu: sütunlar statüler, kartlar alt görevler.
 * Kart sürüklenince mevcut statü işlemi (app_subtask_transition) gönderilir; yetki kuralları aynıdır.
 */
#[IsGranted(User::ROLE_USER)]
final class BoardController extends AbstractController
{
    public function __construct(
        private readonly SubTaskRepository $subTasks,
        private readonly UserRepository $users,
        private readonly BoardBuilder $board,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Ortak pano: devam eden tüm projeler; proje, departman ve kişiye göre süzülür. */
    #[Route('/pano', name: 'app_board', methods: ['GET'])]
    public function index(Request $request, ProjectRepository $projects, #[CurrentUser] User $user): Response
    {
        $openProjects = $projects->search(null, 'open');
        $code = (string) $request->query->get('proje', '');
        $project = null;
        foreach ($openProjects as $candidate) {
            if ($candidate->getCode() === $code) {
                $project = $candidate;
            }
        }

        return $this->renderBoard($request, $user, $project, [
            'projects' => $openProjects,
            'selectedProject' => $project,
        ]);
    }

    /** Proje panosu: yalnızca bu projenin işleri. */
    #[Route('/projeler/{code}/pano', name: 'app_project_board', methods: ['GET'])]
    public function project(Request $request, #[MapEntity(mapping: ['code' => 'code'])] Project $project, #[CurrentUser] User $user): Response
    {
        return $this->renderBoard($request, $user, $project, ['project' => $project]);
    }

    /** @param array<string, mixed> $extra */
    private function renderBoard(Request $request, User $user, ?Project $project, array $extra): Response
    {
        $department = Department::tryFrom((string) $request->query->get('departman', ''));
        [$assignee, $assigneeKey] = $this->resolveAssignee((string) $request->query->get('kisi', ''), $user);
        $doneSince = $this->clock->now()->modify(sprintf('-%d days', BoardBuilder::DONE_DAYS))->setTime(0, 0);

        $cards = $this->subTasks->findForBoard($doneSince, $project, $department, $assignee);

        return $this->render('board/index.html.twig', $extra + [
            'project' => null,
            'columns' => $this->board->columns($cards),
            'statuses' => array_combine(
                array_map(static fn (WorkStatus $s) => $s->value, BoardBuilder::COLUMNS),
                BoardBuilder::COLUMNS,
            ),
            'cardCount' => count($cards),
            'departments' => Department::cases(),
            'selectedDepartment' => $department,
            'people' => $this->users->createAssignableQueryBuilder()->getQuery()->getResult(),
            'selectedPerson' => $assigneeKey,
            'filtered' => null !== $department || null !== $assignee || isset($extra['selectedProject']),
            'doneDays' => BoardBuilder::DONE_DAYS,
        ]);
    }

    /**
     * "kisi" parametresi: "ben" (giriş yapan) veya kullanıcı id'si. Geçersizse filtre yok.
     *
     * @return array{0: ?User, 1: string}
     */
    private function resolveAssignee(string $value, User $me): array
    {
        if ('ben' === $value) {
            return [$me, 'ben'];
        }
        if (ctype_digit($value) && null !== $person = $this->users->find((int) $value)) {
            return [$person, $value];
        }

        return [null, ''];
    }
}
