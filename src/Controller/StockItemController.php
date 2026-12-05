<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\StockItem;
use App\Entity\User;
use App\Form\StockItemType;
use App\Repository\BrandRepository;
use App\Repository\CategoryRepository;
use App\Repository\StockItemRepository;
use App\Repository\StockMovementRepository;
use App\Service\StockItemFilter;
use App\Service\StockService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Stok kartları: herkes görür; depo sorumlusu (ve yönetici) ekler/düzenler. Fiyatları yalnızca depo görür. */
#[Route('/stok')]
final class StockItemController extends AbstractController
{
    /** /stok/kategoriler, /stok/yeni gibi adreslerle çakışmaz. */
    private const CODE = '[A-Z]{2,5}-\d{4,}';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: 'app_stock_index', methods: ['GET'])]
    public function index(
        Request $request,
        StockItemRepository $items,
        CategoryRepository $categories,
        BrandRepository $brands,
        StockItemFilter $filter,
    ): Response {
        $q = trim((string) $request->query->get('q', ''));
        $status = (string) $request->query->get('durum', 'active');
        if (!in_array($status, ['active', 'inactive', 'all'], true)) {
            $status = 'active';
        }
        $criticalOnly = '1' === (string) $request->query->get('kritik', '');
        $category = $this->findById($categories, $request->query->get('kategori'));
        $brand = $this->findById($brands, $request->query->get('marka'));
        $rawAttributes = $request->query->all('ozellik');

        $list = $items->search($q ?: null, $category, $brand, $criticalOnly, $status);
        $criteria = [];
        if ($category instanceof Category) {
            $criteria = $filter->criteria($category, $rawAttributes);
            $list = $filter->apply($list, $criteria);
        }

        return $this->render('stock/item/index.html.twig', [
            'items' => $list,
            'q' => $q,
            'status' => $status,
            'critical_only' => $criticalOnly,
            'category' => $category,
            'brand' => $brand,
            'attribute_input' => $rawAttributes,
            'categories' => $categories->findAllOrdered(),
            'brands' => $brands->findAllOrdered(),
            'critical_count' => $items->countCritical(),
            'has_any' => $items->count([]) > 0,
            'is_filtered' => '' !== $q || $criticalOnly || null !== $category || null !== $brand || 'active' !== $status || [] !== $criteria,
        ]);
    }

    #[Route('/yeni', name: 'app_stock_new', methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_DEPO)]
    public function new(Request $request, CategoryRepository $categories, StockService $stock, #[CurrentUser] User $user): Response
    {
        $category = $this->findById($categories, $request->query->get('kategori'));
        if (!$category instanceof Category || !$category->isActive()) {
            return $this->render('stock/item/choose_category.html.twig', [
                'categories' => $categories->findBy(['active' => true], ['name' => 'ASC']),
            ]);
        }

        $item = new StockItem($category, $user);
        $form = $this->createForm(StockItemType::class, $item, [
            'category' => $category,
            'is_new' => true,
            'show_price' => $this->isGranted(User::ROLE_DEPO),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $opening = trim((string) $form->get('openingQuantity')->getData());
            try {
                $stock->create($item, '' === $opening ? '0' : $opening, $user);
                $this->addFlash('success', sprintf('"%s" eklendi (%s).', $item->getName(), $item->getCode()));

                return $this->redirectToRoute('app_stock_show', ['code' => $item->getCode()], Response::HTTP_SEE_OTHER);
            } catch (\InvalidArgumentException $e) {
                $form->get('openingQuantity')->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('stock/item/new.html.twig', [
            'form' => $form,
            'category' => $category,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{code}', name: 'app_stock_show', requirements: ['code' => self::CODE], methods: ['GET'])]
    public function show(
        #[MapEntity(mapping: ['code' => 'code'], message: 'Stok kartı bulunamadı.')] StockItem $item,
        StockMovementRepository $movements,
    ): Response {
        return $this->render('stock/item/show.html.twig', [
            'item' => $item,
            'movements' => $movements->findForItem($item),
        ]);
    }

    #[Route('/{code}/duzenle', name: 'app_stock_edit', requirements: ['code' => self::CODE], methods: ['GET', 'POST'])]
    #[IsGranted(User::ROLE_DEPO)]
    public function edit(Request $request, #[MapEntity(mapping: ['code' => 'code'], message: 'Stok kartı bulunamadı.')] StockItem $item): Response
    {
        $form = $this->createForm(StockItemType::class, $item, [
            'category' => $item->getCategory(),
            'show_price' => $this->isGranted(User::ROLE_DEPO),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" güncellendi (%s).', $item->getName(), $item->getCode()));

            return $this->redirectToRoute('app_stock_show', ['code' => $item->getCode()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('stock/item/edit.html.twig', [
            'form' => $form,
            'item' => $item,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    /**
     * Sorgudaki id'den kayıt; boş/geçersiz değerde null.
     *
     * @template T of object
     *
     * @param \Doctrine\Persistence\ObjectRepository<T> $repository
     *
     * @return T|null
     */
    private function findById(object $repository, mixed $id): ?object
    {
        $id = filter_var($id, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return false === $id ? null : $repository->find($id);
    }
}
