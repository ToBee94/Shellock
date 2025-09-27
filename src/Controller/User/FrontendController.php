<?php

namespace Shellock\Controller\User;

use Shellock\Entity\User;
use Shellock\Service\UserManagementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class FrontendController extends AbstractController
{
    public function __construct(
        private UserManagementService $userManagementService
    ) {}

    #[Route('/users', name: 'users')]
    public function index(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        // Check permissions
        if (!$user->hasPermission('manage_users')) {
            $this->addFlash('error', 'Insufficient permissions to manage users');
            return $this->redirectToRoute('dashboard');
        }

        try {
            $users = $this->userManagementService->getUsersForUnit($user);

            return $this->render('users/index.html.twig', [
                'users' => $users,
                'currentUser' => $user
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('dashboard');
        }
    }

    #[Route('/profile', name: 'profile')]
    public function profile(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        return $this->render('user/profile.html.twig', [
            'user' => $user,
        ]);
    }
}