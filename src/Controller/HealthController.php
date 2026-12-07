<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** İzleme için: uygulama ve veritabanı ayakta mı? Girişsiz açılır, bilgi sızdırmaz. */
final class HealthController extends AbstractController
{
    #[Route('/saglik', name: 'app_health', methods: ['GET'])]
    public function __invoke(Connection $db): JsonResponse
    {
        try {
            $db->executeQuery('SELECT 1')->fetchOne();
        } catch (\Throwable) {
            return new JsonResponse(['status' => 'error'], 503, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse(['status' => 'ok'], 200, ['Cache-Control' => 'no-store']);
    }
}
