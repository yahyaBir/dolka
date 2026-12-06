<?php

namespace App\Controller;

use App\Entity\User;
use App\Enum\WorkStatus;
use App\Repository\SubTaskRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Çalışanın kendi açık alt görevleri: telefondan/tabletten tek dokunuşla ilerletilir. */
#[IsGranted(User::ROLE_USER)]
final class MyWorkController extends AbstractController
{
    /** Bölümlerin gösterim sırası ve başlıkları. */
    public const SECTIONS = [
        'in_progress' => 'Devam ediyor',
        'todo' => 'Yapılacak',
        'review' => 'Kontrolde (onay bekliyor)',
        'on_hold' => 'Beklemede',
    ];

    #[Route('/islerim', name: 'app_my_work', methods: ['GET'])]
    public function index(SubTaskRepository $subTasks, #[CurrentUser] User $user): Response
    {
        $groups = array_fill_keys(array_keys(self::SECTIONS), []);
        foreach ($subTasks->findOpenForAssignee($user) as $subTask) {
            $groups[$subTask->getStatus()->value][] = $subTask;
        }

        return $this->render('my_work/index.html.twig', [
            'groups' => array_filter($groups),
            'sections' => self::SECTIONS,
            'recentlyDone' => $subTasks->findRecentlyDoneForAssignee($user, 10),
        ]);
    }
}
