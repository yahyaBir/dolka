<?php

namespace App\Controller;

use App\Entity\Supplier;
use App\Entity\User;
use App\Form\SupplierType;
use App\Repository\SupplierRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Tedarikçiler ve iletişim bilgileri. Silme yok (stok kartları bağlı); kullanılmayacaksa pasif yapılır. */
#[Route('/stok/tedarikciler')]
#[IsGranted(User::ROLE_DEPO)]
final class SupplierController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SupplierRepository $suppliers,
    ) {
    }

    #[Route('', name: 'app_supplier_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));

        $qb = $this->suppliers->createQueryBuilder('s')
            ->orderBy('s.active', 'DESC')
            ->addOrderBy('s.name', 'ASC');
        if ('' !== $q) {
            $term = '%'.strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $qb->andWhere("LOWER(s.name) LIKE :q ESCAPE '!' OR LOWER(s.contactName) LIKE :q ESCAPE '!'")
                ->setParameter('q', $term);
        }

        return $this->render('stock/supplier/index.html.twig', [
            'suppliers' => $qb->getQuery()->getResult(),
            'q' => $q,
        ]);
    }

    #[Route('/yeni', name: 'app_supplier_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $supplier = new Supplier();
        $form = $this->createForm(SupplierType::class, $supplier, ['with_active' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($supplier);
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" eklendi.', $supplier->getName()));

            return $this->redirectToRoute('app_supplier_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('stock/supplier/new.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}/duzenle', name: 'app_supplier_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Supplier $supplier): Response
    {
        $originalName = $supplier->getName();
        $form = $this->createForm(SupplierType::class, $supplier);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" güncellendi.', $supplier->getName()));

            return $this->redirectToRoute('app_supplier_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('stock/supplier/edit.html.twig', [
            'form' => $form,
            'supplier' => $supplier,
            'original_name' => $originalName,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }
}
