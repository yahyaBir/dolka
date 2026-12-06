<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ProjectRepository;
use App\Repository\SubTaskRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard')]
    public function index(
        SubTaskRepository $subTasks,
        ProjectRepository $projects,
        ClockInterface $clock,
        #[CurrentUser] User $user,
    ): Response {
        // Kendi açık işlerim: statü başına adet (İşlerim ekranındaki sırayla)
        $myCounts = array_fill_keys(array_keys(MyWorkController::SECTIONS), 0);
        foreach ($subTasks->findOpenForAssignee($user) as $subTask) {
            ++$myCounts[$subTask->getStatus()->value];
        }

        $admin = null;
        if ($this->isGranted(User::ROLE_ADMIN)) {
            $today = $clock->now()->setTime(0, 0);
            // isOverdue() süzgeci: SQLite'ta tarih sütunu ile datetime parametresi metin olarak
            // karşılaştırılınca termini bugün olanlar da gelebiliyor.
            $admin = [
                'inReview' => $subTasks->findInReview(),
                'overdueSubTasks' => array_values(array_filter($subTasks->findOverdue($today), static fn ($s) => $s->isOverdue($today))),
                'overdueProjects' => array_values(array_filter($projects->findOverdue($today), static fn ($p) => $p->isOverdue($today))),
            ];
        }

        return $this->render('dashboard/index.html.twig', [
            'myCounts' => $myCounts,
            'myTotal' => array_sum($myCounts),
            'sections' => MyWorkController::SECTIONS,
            'admin' => $admin,
        ]);
    }
}
