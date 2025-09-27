<?php

namespace Shellock\Controller\SshKey;

use Shellock\Service\SshKeyManagementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

class ApiController extends AbstractController
{
    public function __construct(
        private SshKeyManagementService $sshKeyManagementService
    ) {}

    #[Route('/api/ssh-keys/{serverId}/{username}', name: 'api_ssh_keys_for_server', methods: ['GET'])]
    public function getKeysForServer(string $serverId, string $username): JsonResponse
    {
        try {
            $keys = $this->sshKeyManagementService->getKeysForServerUser($serverId, $username);
            return new JsonResponse(['keys' => $keys], 200);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        }
    }

    #[Route('/api/user/ssh-keys', name: 'api_user_ssh_keys', methods: ['GET', 'POST'])]
    public function userSshKeys(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_ssh_keys')) {
            return new JsonResponse(['error' => 'Insufficient permissions to manage SSH keys'], 403);
        }

        if ($request->getMethod() === 'GET') {
            $keys = $this->sshKeyManagementService->getUserSshKeys($user);
            return new JsonResponse(['keys' => $keys]);
        }

        // POST - Add new SSH key
        $data = json_decode($request->getContent(), true);

        if (!isset($data['name'], $data['publicKey'])) {
            return new JsonResponse(['error' => 'Missing required fields'], 400);
        }

        try {
            $sshKey = $this->sshKeyManagementService->addSshKey(
                $user,
                $data['name'],
                $data['publicKey'],
                $data['comment'] ?? null
            );

            return new JsonResponse([
                'message' => 'SSH key added successfully',
                'key' => $sshKey
            ], 201);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/api/user/ssh-keys/{keyId}', name: 'api_user_ssh_key_delete', methods: ['DELETE'])]
    public function deleteSshKey(string $keyId): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_ssh_keys')) {
            return new JsonResponse(['error' => 'Insufficient permissions to delete SSH keys'], 403);
        }

        try {
            $this->sshKeyManagementService->deleteSshKey($user, $keyId);
            return new JsonResponse(['message' => 'SSH key deleted successfully']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        }
    }

    #[Route('/api/user/ssh-keys/{keyId}/toggle', name: 'api_user_ssh_key_toggle', methods: ['PATCH'])]
    public function toggleSshKey(string $keyId): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_ssh_keys')) {
            return new JsonResponse(['error' => 'Insufficient permissions to modify SSH keys'], 403);
        }

        try {
            $sshKey = $this->sshKeyManagementService->toggleSshKey($user, $keyId);
            return new JsonResponse([
                'message' => 'SSH key status updated',
                'key' => $sshKey
            ]);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        }
    }
}