<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\StockItem;
use App\Entity\User;
use App\Repository\BrandRepository;
use App\Repository\CategoryRepository;
use App\Repository\StockItemRepository;
use App\Service\StockItemFilter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Yazdırılabilir QR etiketleri. QR, kartın tam adresini taşır: telefon kamerasıyla okutulunca kart açılır,
 * oradan giriş/çıkış yapılır. Toplu etiket, stok listesindeki süzgeçlerle aynı parametreleri alır (yalnız aktif kartlar).
 */
#[Route('/stok')]
#[IsGranted(User::ROLE_DEPO)]
final class StockLabelController extends AbstractController
{
    public const MAX_LABELS = 300;

    #[Route('/{code}/etiket', name: 'app_stock_label', requirements: ['code' => StockItemController::CODE], methods: ['GET'])]
    public function one(#[MapEntity(mapping: ['code' => 'code'], message: 'Stok kartı bulunamadı.')] StockItem $item, Request $request): Response
    {
        $copies = max(1, min(60, $request->query->getInt('adet', 1)));

        return $this->render('stock/label/print.html.twig', ['items' => array_fill(0, $copies, $item), 'truncated' => false, 'back' => $this->generateUrl('app_stock_show', ['code' => $item->getCode()])]);
    }

    #[Route('/etiketler', name: 'app_stock_labels', methods: ['GET'])]
    public function many(Request $request, StockItemRepository $items, CategoryRepository $categories, BrandRepository $brands, StockItemFilter $filter): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $category = self::find($categories, $request->query->get('kategori'));
        $brand = self::find($brands, $request->query->get('marka'));
        $list = $items->search($q ?: null, $category, $brand, '1' === (string) $request->query->get('kritik', ''), 'active');
        if ($category instanceof Category) {
            $list = $filter->apply($list, $filter->criteria($category, $request->query->all('ozellik')));
        }

        return $this->render('stock/label/print.html.twig', [
            'items' => array_slice($list, 0, self::MAX_LABELS),
            'truncated' => count($list) > self::MAX_LABELS,
            'back' => $this->generateUrl('app_stock_index', $request->query->all()),
        ]);
    }

    private static function find(object $repository, mixed $id): ?object
    {
        $id = filter_var($id, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return false === $id ? null : $repository->find($id);
    }
}
