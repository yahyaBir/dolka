<?php

namespace App\Controller;

use App\Entity\SubTask;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// GEÇİCİ İSKELET — Faz 2 planlama ekranlarında doldurulacak.
final class SubTaskController extends AbstractController
{
    #[Route('/alt-gorevler/{id}', name: 'app_subtask_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(SubTask $subTask): Response
    {
        return $this->render('subtask/show.html.twig', ['subtask' => $subTask]);
    }
}
