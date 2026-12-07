<?php

namespace App\Controller;

use App\Entity\MachineType;
use App\Entity\User;
use App\Form\MachineTypeType;
use App\Repository\MachineTypeRepository;
use App\Repository\StockItemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Makine tipleri: liste + aynı sayfada ekleme, düzenleme. Silme yok (projeler bağlı). */
#[Route('/makine-tipleri')]
#[IsGranted(User::ROLE_ADMIN)]
final class MachineTypeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MachineTypeRepository $machineTypes,
    ) {
    }

    #[Route('', name: 'app_machine_type_index', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $machineType = new MachineType();
        $form = $this->createForm(MachineTypeType::class, $machineType, [
            'with_active' => false,
            'action' => $this->generateUrl('app_machine_type_index'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($machineType);
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" eklendi.', $machineType->getName()));

            return $this->redirectToRoute('app_machine_type_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('machine_type/index.html.twig', [
            'machine_types' => $this->machineTypes->findAllOrdered(),
            'form' => $form,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}/duzenle', name: 'app_machine_type_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, MachineType $machineType): Response
    {
        $originalName = $machineType->getName();
        $form = $this->createForm(MachineTypeType::class, $machineType);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" güncellendi.', $machineType->getName()));

            return $this->redirectToRoute('app_machine_type_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('machine_type/edit.html.twig', [
            'form' => $form,
            'machine_type' => $machineType,
            'original_name' => $originalName,
        ], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    /** Tipin iş şablonu: görev → alt görev → malzeme ağacı (salt okunur; değiştirmek için projeden yeniden kaydedilir). */
    #[Route('/{id}/sablon', name: 'app_machine_type_template', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function template(MachineType $machineType, StockItemRepository $stockItems): Response
    {
        $ids = [];
        foreach ($machineType->getTemplate()['tasks'] ?? [] as $task) {
            foreach ($task['subTasks'] as $sub) {
                array_push($ids, ...array_column($sub['materials'], 'item'));
            }
        }
        $items = [];
        foreach ([] === $ids ? [] : $stockItems->findBy(['id' => array_unique($ids)]) as $item) {
            $items[$item->getId()] = $item;
        }

        return $this->render('machine_type/template.html.twig', ['machine_type' => $machineType, 'items' => $items]);
    }

    #[Route('/{id}/sablon/kaldir', name: 'app_machine_type_template_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function removeTemplate(Request $request, MachineType $machineType): Response
    {
        if ($this->isCsrfTokenValid('template_remove_'.$machineType->getId(), (string) $request->request->get('_token'))) {
            $machineType->setTemplate(null, null, null);
            $this->em->flush();
            $this->addFlash('success', sprintf('"%s" şablonu kaldırıldı.', $machineType->getName()));
        } else {
            $this->addFlash('error', 'Oturum süresi doldu. Sayfayı yenileyip tekrar deneyin.');
        }

        return $this->redirectToRoute('app_machine_type_template', ['id' => $machineType->getId()], Response::HTTP_SEE_OTHER);
    }
}
