<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/kullanicilar')]
#[IsGranted(User::ROLE_ADMIN)]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly UserRepository $users,
    ) {
    }

    #[Route('', name: 'app_user_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $status = (string) $request->query->get('durum', 'active');

        return $this->render('user/index.html.twig', [
            'users' => $this->users->search($q ?: null, $status),
            'q' => $q,
            'status' => $status,
        ]);
    }

    #[Route('/yeni', name: 'app_user_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $user = new User();
        $form = $this->createForm(UserType::class, $user, ['is_new' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyPassword($user, $form);
            $this->em->persist($user);
            $this->em->flush();
            $this->addFlash('success', sprintf('%s eklendi.', $user->getFullName()));

            return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/new.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id}/duzenle', name: 'app_user_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Request $request, User $user): Response
    {
        $wasActiveAdmin = $user->isAdmin() && $user->isActive();
        $form = $this->createForm(UserType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $wasActiveAdmin && (!$user->isAdmin() || !$user->isActive()) && 0 === $this->users->countActiveAdmins()) {
            // Not: form verisi işlendiği için bu kullanıcı sayıma artık yönetici olarak girmiyor; sayı = diğer aktif yöneticiler.
            $form->addError(new FormError('Sistemde en az bir aktif yönetici kalmalı. Önce başka bir yönetici ekleyin.'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyPassword($user, $form);
            $this->em->flush();
            $this->addFlash('success', sprintf('%s güncellendi.', $user->getFullName()));

            return $this->redirectToRoute('app_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('user/edit.html.twig', ['form' => $form, 'user' => $user], new Response(null, $form->isSubmitted() ? 422 : 200));
    }

    private function applyPassword(User $user, FormInterface $form): void
    {
        $plain = $form->get('plainPassword')->getData();
        if (is_string($plain) && '' !== $plain) {
            $user->setPassword($this->hasher->hashPassword($user, $plain));
        }
    }
}
