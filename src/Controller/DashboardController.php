<?php

namespace App\Controller;

use App\Entity\User;
use App\Enum\CountStatus;
use App\Repository\ActivityLogRepository;
use App\Repository\ProjectRepository;
use App\Repository\StockCountRepository;
use App\Repository\StockItemRepository;
use App\Repository\SubTaskRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Genel bakış. Herkes: kendi açık işleri. Yönetici: onay bekleyenler, gecikenler, proje ilerlemesi, departman yükü,
 * son etkinlikler. Depo sorumlusu ve yönetici: kritik stoklar ve açık sayımlar.
 */
final class DashboardController extends AbstractController
{
    private const CRITICAL_LIMIT = 8;
    private const ACTIVITY_LIMIT = 10;

    #[Route('/', name: 'app_dashboard')]
    public function index(
        SubTaskRepository $subTasks,
        ProjectRepository $projects,
        StockItemRepository $stockItems,
        StockCountRepository $counts,
        ActivityLogRepository $activity,
        ClockInterface $clock,
        #[CurrentUser] User $user,
    ): Response {
        // Kendi açık işlerim: statü başına adet (İşlerim ekranındaki sırayla)
        $myCounts = array_fill_keys(array_keys(MyWorkController::SECTIONS), 0);
        foreach ($subTasks->findOpenForAssignee($user) as $subTask) {
            ++$myCounts[$subTask->getStatus()->value];
        }
        $today = $clock->now()->setTime(0, 0);

        $admin = null;
        if ($this->isGranted(User::ROLE_ADMIN)) {
            $openProjects = $projects->search(null, 'open');
            // isOverdue() süzgeci: SQLite'ta tarih sütunu ile datetime parametresi metin olarak
            // karşılaştırılınca termini bugün olanlar da gelebiliyor.
            $admin = [
                'inReview' => $subTasks->findInReview(),
                'overdueSubTasks' => array_values(array_filter($subTasks->findOverdue($today), static fn ($s) => $s->isOverdue($today))),
                'overdueProjects' => array_values(array_filter($projects->findOverdue($today), static fn ($p) => $p->isOverdue($today))),
                'openProjects' => $openProjects,
                'progress' => $projects->progressFor($openProjects),
                'departmentLoad' => $subTasks->departmentLoad($today),
                'activity' => $activity->findRecent(self::ACTIVITY_LIMIT),
            ];
        }

        $stock = null;
        if ($this->isGranted(User::ROLE_DEPO)) {
            $stock = [
                'critical' => $stockItems->findCritical(self::CRITICAL_LIMIT),
                'criticalTotal' => $stockItems->countCritical(),
                'openCounts' => $counts->findBy(['status' => CountStatus::Open], ['createdAt' => 'ASC']),
            ];
        }

        return $this->render('dashboard/index.html.twig', [
            'myCounts' => $myCounts,
            'myTotal' => array_sum($myCounts),
            'sections' => MyWorkController::SECTIONS,
            'admin' => $admin,
            'stock' => $stock,
        ]);
    }
}
