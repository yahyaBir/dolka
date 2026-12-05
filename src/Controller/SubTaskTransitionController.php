<?php

namespace App\Controller;

use App\Entity\SubTask;
use App\Entity\User;
use App\Exception\TransitionNotAllowedException;
use App\Service\SubTaskTransitioner;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Alt görev statü düğmelerinin (templates/subtask/_actions.html.twig) hedefi. */
final class SubTaskTransitionController extends AbstractController
{
    #[Route('/alt-gorevler/{id}/islem/{transition}', name: 'app_subtask_transition', requirements: ['id' => '\d+', 'transition' => '[a-z_]+'], methods: ['POST'])]
    public function __invoke(SubTask $subTask, string $transition, Request $request, SubTaskTransitioner $transitioner, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('subtask_transition_'.$subTask->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Oturum süresi dolmuş olabilir. Sayfayı yenileyip tekrar deneyin.');

            return $this->back($request, $subTask);
        }

        try {
            $transitioner->apply($subTask, $transition, $user, $request->request->get('note'));
            $this->addFlash('success', sprintf('"%s": %s.', $subTask->getTitle(), mb_strtolower($subTask->getStatus()->label())));
        } catch (TransitionNotAllowedException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($request, $subTask);
    }

    /** İşlemin yapıldığı sayfaya geri döner (yalnızca aynı site içi adresler). */
    private function back(Request $request, SubTask $subTask): RedirectResponse
    {
        // Yalnızca aynı sitedeki sayfaya, göreli yol olarak dön. Şema/port karşılaştırılmaz:
        // HTTPS'i sonlandıran bir proxy arkasında da çalışır, başka siteye yönlendirme yapılamaz.
        $referer = parse_url((string) $request->headers->get('referer'));
        $path = $referer['path'] ?? '';
        if (($referer['host'] ?? null) === $request->getHost() && str_starts_with($path, '/') && !str_starts_with($path, '//')) {
            $query = isset($referer['query']) ? '?'.$referer['query'] : '';

            return $this->redirect($path.$query, Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_subtask_show', ['id' => $subTask->getId()], Response::HTTP_SEE_OTHER);
    }
}
