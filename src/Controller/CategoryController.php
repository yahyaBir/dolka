<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\StockItem;
use App\Entity\User;
use App\Form\CategoryType;
use App\Repository\CategoryRepository;
use App\Repository\StockItemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Stok kategorileri ve kategoriye özel teknik alanlar. Silme yok (kartlar bağlı); kullanılmayacaksa pasif yapılır.
 */
#[Route('/stok/kategoriler')]
#[IsGranted(User::ROLE_DEPO)]
final class CategoryController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CategoryRepository $categories,
        private readonly StockItemRepository $stockItems,
    ) {
    }

    #[Route('', name: 'app_category_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('stock/category/index.html.twig', [
            'rows' => $this->categories->findAllWithItemCounts(),
        ]);
    }

    #[Route('/yeni', name: 'app_category_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $category = new Category();
        $form = $this->createForm(CategoryType::class, $category, ['with_active' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->renumber($category);
            $this->em->persist($category);
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" kategorisi eklendi.', $category->getName()));

            return $this->redirectToRoute('app_category_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('stock/category/new.html.twig', [
            'form' => $form,
            'attribute_usage' => [],
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}/duzenle', name: 'app_category_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Category $category): Response
    {
        $originalName = $category->getName();
        $originalPrefix = $category->getPrefix();
        $itemCount = $this->stockItems->count(['category' => $category]);
        $prefixLocked = $itemCount > 0;

        $usage = $prefixLocked ? $this->attributeUsage($category) : [];
        $originalTypes = [];
        foreach ($category->getAttributes() as $attribute) {
            $originalTypes[$attribute->getId()] = $attribute->getType();
        }

        $form = $this->createForm(CategoryType::class, $category, ['prefix_locked' => $prefixLocked]);
        $form->handleRequest($request);

        // Devre dışı alan zaten yok sayılır; yine de mevcut kodlar bozulmasın diye kısaltmayı geri yaz.
        if ($prefixLocked && $category->getPrefix() !== $originalPrefix) {
            $category->setPrefix($originalPrefix);
        }

        // Değeri dolu alanın türü değişirse kayıtlı değerler yeni türe uymaz ("Paslanmaz 304" sayı olamaz).
        if ($form->isSubmitted()) {
            foreach ($form->get('attributes') as $row) {
                $attribute = $row->getData();
                $id = $attribute instanceof CategoryAttribute ? $attribute->getId() : null;
                if (null !== $id && ($usage[$id] ?? 0) > 0 && $attribute->getType() !== $originalTypes[$id]) {
                    $row->get('type')->addError(new FormError(sprintf(
                        '%d stok kartında bu alanın değeri var; türü değiştirilemez. Yeni türde ayrı bir alan ekleyin.',
                        $usage[$id],
                    )));
                }
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->renumber($category);
            $this->forgetRemovedAttributes($category, array_keys($originalTypes));
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" kategorisi güncellendi.', $category->getName()));

            return $this->redirectToRoute('app_category_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('stock/category/edit.html.twig', [
            'form' => $form,
            'category' => $category,
            'original_name' => $originalName,
            'item_count' => $itemCount,
            'attribute_usage' => $usage,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    /**
     * Kaldırılan alanların değerleri kartlardan da silinir (JSON'da sahipsiz değer kalmasın).
     *
     * @param list<int> $originalIds
     */
    private function forgetRemovedAttributes(Category $category, array $originalIds): void
    {
        $currentIds = array_map(static fn (CategoryAttribute $a) => $a->getId(), $category->getAttributes()->toArray());
        $removed = array_diff($originalIds, $currentIds);
        if ([] === $removed) {
            return;
        }
        foreach ($this->stockItems->findBy(['category' => $category]) as $item) {
            foreach ($removed as $id) {
                $item->forgetAttributeValue($id);
            }
        }
    }

    /** Alanlar formdaki sırayla 1, 2, 3… numaralanır (silinen satırlardan kalan boşluklar kapanır). */
    private function renumber(Category $category): void
    {
        $attributes = $category->getAttributes()->toArray();
        usort($attributes, static fn (CategoryAttribute $a, CategoryAttribute $b) => [0 === $a->getPosition() ? PHP_INT_MAX : $a->getPosition()] <=> [0 === $b->getPosition() ? PHP_INT_MAX : $b->getPosition()]);
        foreach ($attributes as $i => $attribute) {
            $attribute->setPosition($i + 1);
        }
    }

    /**
     * Her alan için değeri dolu stok kartı sayısı: [attributeId => int]. Silmeden önce JS uyarısında kullanılır.
     *
     * @return array<int, int>
     */
    private function attributeUsage(Category $category): array
    {
        $values = $this->em->createQueryBuilder()
            ->select('i.attributeValues')
            ->from(StockItem::class, 'i')
            ->where('i.category = :category')
            ->setParameter('category', $category)
            ->getQuery()->getSingleColumnResult();

        $usage = [];
        foreach ($values as $row) {
            // Tekil alan seçiminde JSON sürücüye göre ham metin olarak gelebilir.
            $row = is_string($row) ? (json_decode($row, true) ?: []) : (array) $row;
            foreach (array_keys($row) as $attributeId) {
                $usage[(int) $attributeId] = ($usage[(int) $attributeId] ?? 0) + 1;
            }
        }

        return $usage;
    }
}
