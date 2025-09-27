<?php

namespace Shellock\Controller\Server;

use Shellock\Entity\User;
use Shellock\Service\ServerManagementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class FrontendController extends AbstractController
{
    public function __construct(
        private ServerManagementService $serverManagementService
    ) {}

    #[Route('/servers', name: 'servers')]
    public function index(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        // Check permissions
        if (!$user->hasPermission('manage_servers')) {
            $this->addFlash('error', 'Insufficient permissions to manage servers');
            return $this->redirectToRoute('dashboard');
        }

        try {
            $servers = $this->serverManagementService->getServersForUser($user);

            return $this->render('servers/index.html.twig', [
                'servers' => $servers,
                'currentUser' => $user
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('dashboard');
        }
    }

    #[Route('/servers/{serverId}', name: 'servers_show')]
    public function show(string $serverId): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        // Check permissions
        if (!$user->hasPermission('manage_servers')) {
            $this->addFlash('error', 'Insufficient permissions to view server details');
            return $this->redirectToRoute('dashboard');
        }

        try {
            $serverDetails = $this->serverManagementService->getServerDetails($user, $serverId);

            return $this->render('servers/show.html.twig', [
                'server' => (object) $serverDetails['server'],
                'serverUsers' => $serverDetails['serverUsers'],
                'userAccess' => $serverDetails['userAccess'],
                'currentUser' => $user
            ]);
        } catch (\InvalidArgumentException $e) {
            throw $this->createNotFoundException('Server not found');
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('servers');
        }
    }
}
