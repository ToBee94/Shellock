<?php

namespace Shellock\Controller\SshKey;

use Shellock\Entity\User;
use Shellock\Service\SshKeyManagementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class FrontendController extends AbstractController
{
    public function __construct(
        private SshKeyManagementService $sshKeyManagementService
    ) {}

    #[Route('/ssh-keys', name: 'ssh_keys')]
    public function index(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        // Check permissions
        if (!$user->hasPermission('manage_ssh_keys')) {
            $this->addFlash('error', 'Insufficient permissions to manage SSH keys');
            return $this->redirectToRoute('dashboard');
        }

        $sshKeys = $this->sshKeyManagementService->getUserSshKeys($user);
        $keyStats = $this->sshKeyManagementService->getKeyStatistics($user);

        return $this->render('ssh_keys/index.html.twig', [
            'sshKeys' => $sshKeys,
            'keyStats' => $keyStats,
            'currentUser' => $user
        ]);
    }
}