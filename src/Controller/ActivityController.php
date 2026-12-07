<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ActivityLogRepository;
use App\Repository\ProjectRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Tüm etkinlik geçmişi (yönetici): proje ve kişiye göre süzülür, 50'şer sayfa. */
#[IsGranted(User::ROLE_ADMIN)]
final class ActivityController extends AbstractController
{
    private const PER_PAGE = 50;

    #[Route('/etkinlik', name: 'app_activity_index', methods: ['GET'])]
    public function index(Request $request, ActivityLogRepository $logs, ProjectRepository $projects, UserRepository $users): Response
    {
        $code = trim((string) $request->query->get('proje', ''));
        $project = '' === $code ? null : $projects->findOneBy(['code' => $code]);
        $actorId = $request->query->getInt('kisi');
        $actor = $actorId > 0 ? $users->find($actorId) : null;
        $page = max(1, $request->query->getInt('sayfa', 1));

        $rows = $logs->search($project, $actor, $page, self::PER_PAGE);
        $hasNext = count($rows) > self::PER_PAGE;

        return $this->render('activity/index.html.twig', [
            'logs' => array_slice($rows, 0, self::PER_PAGE),
            'page' => $page,
            'hasNext' => $hasNext,
            'project' => $project,
            'actor' => $actor,
            'projects' => $projects->findBy([], ['codeYear' => 'DESC', 'codeSequence' => 'DESC']),
            'users' => $users->findBy([], ['fullName' => 'ASC']),
        ]);
    }
}
