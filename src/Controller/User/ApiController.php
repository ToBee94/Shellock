<?php

namespace Shellock\Controller\User;

use Shellock\Service\UserManagementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/users', name: 'api_users_')]
class ApiController extends AbstractController
{
    public function __construct(
        private UserManagementService $userManagementService
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_users')) {
            return new JsonResponse(['error' => 'Insufficient permissions to manage users'], 403);
        }

        try {
            $users = $this->userManagementService->getUsersForUnit($this->getUser());
            return new JsonResponse(['users' => $users]);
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

        if (!$user->hasPermission('manage_users')) {
            return new JsonResponse(['error' => 'Insufficient permissions to create users'], 403);
        }

        $data = json_decode($request->getContent(), true);

        if (!isset($data['email'], $data['password'], $data['username'])) {
            return new JsonResponse(['error' => 'Missing required fields'], 400);
        }

        try {
            $user = $this->userManagementService->createUser(
                $this->getUser(),
                $data['email'],
                $data['password'],
                $data['username'],
                $data['permissions'] ?? null
            );

            return new JsonResponse([
                'message' => 'User created successfully',
                'userId' => $user->getId()->toString()
            ], 201);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/change-password', name: 'change_password', methods: ['PUT'])]
    public function changePassword(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        if (!isset($data['currentPassword'], $data['newPassword'])) {
            return new JsonResponse(['error' => 'Current password and new password are required'], 400);
        }

        try {
            $this->userManagementService->changePassword(
                $this->getUser(),
                $data['currentPassword'],
                $data['newPassword']
            );

            return new JsonResponse(['message' => 'Password changed successfully']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/{userId}', name: 'update', methods: ['PUT'])]
    public function update(string $userId, Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_users')) {
            return new JsonResponse(['error' => 'Insufficient permissions to update users'], 403);
        }

        $data = json_decode($request->getContent(), true);

        try {
            $this->userManagementService->updateUser($this->getUser(), $userId, $data);
            return new JsonResponse(['message' => 'User updated successfully']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{userId}', name: 'delete', methods: ['DELETE'])]
    public function delete(string $userId): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        if (!$user->hasPermission('manage_users')) {
            return new JsonResponse(['error' => 'Insufficient permissions to delete users'], 403);
        }

        try {
            $this->userManagementService->deleteUser($this->getUser(), $userId);
            return new JsonResponse(['message' => 'User deleted successfully']);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/{userId}', name: 'show', methods: ['GET'])]
    public function show(string $userId): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        try {
            $userDetails = $this->userManagementService->getUserDetails($this->getUser(), $userId);
            return new JsonResponse($userDetails);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }
}