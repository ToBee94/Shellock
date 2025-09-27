<?php

namespace Shellock\Controller\Server;

use Shellock\Entity\Server;
use Shellock\Entity\ServerUser;
use Shellock\Service\ServerManagementService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/servers', name: 'api_servers_')]
class ApiController extends AbstractController
{
    public function __construct(
        private ServerManagementService $serverManagementService,
        private EntityManagerInterface $entityManager
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_servers')) {
            return new JsonResponse(['error' => 'Insufficient permissions to manage servers'], 403);
        }

        try {
            $servers = $this->serverManagementService->getServersForUser($this->getUser());
            return new JsonResponse(['servers' => $servers]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_servers')) {
            return new JsonResponse(['error' => 'Insufficient permissions to create servers'], 403);
        }

        $data = json_decode($request->getContent(), true);

        if (!isset($data['hostname'])) {
            return new JsonResponse(['error' => 'Hostname is required'], 400);
        }

        try {
            $server = $this->serverManagementService->createServer(
                $this->getUser(),
                $data['hostname'],
                $data['description'] ?? null
            );

            return new JsonResponse([
                'message' => 'Server created successfully',
                'serverId' => $server->getId()->toString(),
                'registrationCode' => $server->getRegistrationCode()
            ], 201);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 409);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{serverId}', name: 'show', methods: ['GET'])]
    public function show(string $serverId): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_servers')) {
            return new JsonResponse(['error' => 'Insufficient permissions to view servers'], 403);
        }

        try {
            $serverDetails = $this->serverManagementService->getServerDetails($this->getUser(), $serverId);
            return new JsonResponse($serverDetails);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{serverId}/users', name: 'add_user', methods: ['POST'])]
    public function addServerUser(string $serverId, Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_servers')) {
            return new JsonResponse(['error' => 'Insufficient permissions to manage servers'], 403);
        }

        $data = json_decode($request->getContent(), true);

        if (!isset($data['username'])) {
            return new JsonResponse(['error' => 'Username is required'], 400);
        }

        try {
            $serverUser = $this->serverManagementService->addServerUser(
                $this->getUser(),
                $serverId,
                $data['username'],
                $data['description'] ?? null
            );

            return new JsonResponse([
                'message' => 'Server user added successfully',
                'serverUserId' => $serverUser->getId()->toString()
            ], 201);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{serverId}/users/{serverUserId}/access', name: 'manage_user_access', methods: ['POST', 'DELETE'])]
    public function manageUserAccess(string $serverId, string $serverUserId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['userId'])) {
            return new JsonResponse(['error' => 'User ID is required'], 400);
        }

        try {
            if ($request->getMethod() === 'POST') {
                $this->serverManagementService->grantUserAccess(
                    $this->getUser(),
                    $serverId,
                    $serverUserId,
                    $data['userId']
                );
                $message = 'User access granted';
            } else {
                $this->serverManagementService->revokeUserAccess(
                    $this->getUser(),
                    $serverId,
                    $serverUserId,
                    $data['userId']
                );
                $message = 'User access revoked';
            }

            return new JsonResponse(['message' => $message]);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{serverId}/access', name: 'grant_access', methods: ['POST'])]
    public function grantAccess(string $serverId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['userId'], $data['serverUsername'])) {
            return new JsonResponse(['error' => 'User ID and server username are required'], 400);
        }

        try {
            $this->serverManagementService->grantAccess(
                $this->getUser(),
                $serverId,
                $data['userId'],
                $data['serverUsername']
            );

            return new JsonResponse([
                'success' => true,
                'message' => 'Access granted successfully'
            ]);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{serverId}/access/{userId}', name: 'revoke_access', methods: ['DELETE'])]
    public function revokeAccess(string $serverId, string $userId): JsonResponse
    {
        try {
            $this->serverManagementService->revokeAllUserAccess($this->getUser(), $serverId, $userId);

            return new JsonResponse([
                'success' => true,
                'message' => 'Access revoked successfully'
            ]);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/register/{registrationCode}', name: 'register', methods: ['POST'])]
    public function registerServer(string $registrationCode, Request $request): JsonResponse
    {
        $server = $this->entityManager->getRepository(Server::class)
            ->findOneBy(['registrationCode' => $registrationCode]);

        if (!$server) {
            return new JsonResponse(['error' => 'Invalid registration code'], 404);
        }

        if ($server->isRegistered()) {
            return new JsonResponse(['error' => 'Server already registered'], 409);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['hostname'])) {
            $server->setHostname($data['hostname']);
        }

        $server->setIsRegistered(true);
        $server->setLastSeen(new \DateTime());

        // Create default root user
        $rootUser = new ServerUser();
        $rootUser->setUsername('root');
        $rootUser->setDescription('Default root user');
        $rootUser->setServer($server);

        $this->entityManager->persist($rootUser);
        $this->entityManager->flush();

        return new JsonResponse([
            'message' => 'Server registered successfully',
            'serverId' => $server->getId()->toString()
        ]);
    }

    #[Route('/{serverId}/users/{serverUserId}', name: 'delete_user', methods: ['DELETE'])]
    public function deleteServerUser(string $serverId, string $serverUserId): JsonResponse
    {
        try {
            $this->serverManagementService->deleteServerUser($this->getUser(), $serverId, $serverUserId);
            return new JsonResponse(['message' => 'Server user deleted successfully']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{serverId}', name: 'delete', methods: ['DELETE'])]
    public function delete(string $serverId): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_servers')) {
            return new JsonResponse(['error' => 'Insufficient permissions to delete servers'], 403);
        }

        try {
            $this->serverManagementService->deleteServer($this->getUser(), $serverId);
            return new JsonResponse(['message' => 'Server deleted successfully']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }
}