<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Form\ProjectType;
use App\Repository\ActivityLogRepository;
use App\Repository\ProjectRepository;
use App\Service\ProjectCodeGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Projeler: herkes görür, yalnızca yönetici ekler/düzenler. */
#[Route('/projeler')]
final class ProjectController extends AbstractController
{
    private const CODE = 'PRJ-\d{4}-\d{3,}';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'app_project_index', methods: ['GET'])]
    public function index(Request $request, ProjectRepository $projects): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $status = (string) $request->query->get('durum', 'open');
        if ('open' !== $status && 'all' !== $status && null === ProjectStatus::tryFrom($status)) {
            $status = 'open';
        }

        $list = $projects->search($q ?: null, $status);

        return $this->render('project/index.html.twig', [
            'projects' => $list,
            'progress' => $projects->progressFor($list),
            'q' => $q,
            'status' => $status,
            'statuses' => ProjectStatus::cases(),
        ]);
    }

    #[Route('/yeni', name: 'app_project_new', methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function new(Request $request, ProjectCodeGenerator $codes, #[CurrentUser] User $user): Response
    {
        $project = new Project($user);
        $form = $this->createForm(ProjectType::class, $project, ['is_new' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $codes->assign($project);
            $this->em->persist($project);
            $this->em->flush();
            $this->addFlash('success', sprintf('%s oluşturuldu.', $project->getCode()));

            return $this->redirectToRoute('app_project_show', ['code' => $project->getCode()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/new.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{code}', name: 'app_project_show', requirements: ['code' => self::CODE], methods: ['GET'])]
    public function show(#[MapEntity(expr: 'repository.findOneWithTree(code)', message: 'Proje bulunamadı.')] Project $project, ActivityLogRepository $activity): Response
    {
        return $this->render('project/show.html.twig', ['project' => $project, 'activity' => $activity->findForProject($project)]);
    }

    #[Route('/{code}/duzenle', name: 'app_project_edit', requirements: ['code' => self::CODE], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    public function edit(Request $request, #[MapEntity(mapping: ['code' => 'code'])] Project $project): Response
    {
        $form = $this->createForm(ProjectType::class, $project);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('%s güncellendi.', $project->getCode()));

            return $this->redirectToRoute('app_project_show', ['code' => $project->getCode()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('project/edit.html.twig', ['form' => $form, 'project' => $project], new Response(null, $form->isSubmitted() ? 422 : 200));
    }
}
