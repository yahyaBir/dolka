<?php

namespace App\Controller;

use App\Entity\Project;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// GEÇİCİ İSKELET — Faz 2 planlama ekranlarında doldurulacak.
#[Route('/projeler')]
final class ProjectController extends AbstractController
{
    #[Route('/{code}', name: 'app_project_show', requirements: ['code' => 'PRJ-\d{4}-\d{3,}'], methods: ['GET'])]
    public function show(#[MapEntity(mapping: ['code' => 'code'])] Project $project): Response
    {
        return $this->render('project/show.html.twig', ['project' => $project]);
    }
}
