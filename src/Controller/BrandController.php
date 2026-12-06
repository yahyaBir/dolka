<?php

namespace App\Controller;

use App\Entity\Brand;
use App\Entity\User;
use App\Form\BrandType;
use App\Repository\BrandRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Markalar: liste + aynı sayfada ekleme, düzenleme. Silme yok (stok kartları bağlı). */
#[Route('/stok/markalar')]
#[IsGranted(User::ROLE_DEPO)]
final class BrandController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BrandRepository $brands,
    ) {
    }

    #[Route('', name: 'app_brand_index', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $brand = new Brand();
        $form = $this->createForm(BrandType::class, $brand, [
            'with_active' => false,
            'action' => $this->generateUrl('app_brand_index'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($brand);
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" eklendi.', $brand->getName()));

            return $this->redirectToRoute('app_brand_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('stock/brand/index.html.twig', [
            'brands' => $this->brands->findAllOrdered(),
            'form' => $form,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}/duzenle', name: 'app_brand_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, Brand $brand): Response
    {
        $originalName = $brand->getName();
        $form = $this->createForm(BrandType::class, $brand);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" güncellendi.', $brand->getName()));

            return $this->redirectToRoute('app_brand_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('stock/brand/edit.html.twig', [
            'form' => $form,
            'brand' => $brand,
            'original_name' => $originalName,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }
}
