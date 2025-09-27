<?php

namespace Shellock\Service;

use Shellock\Entity\User;
use Shellock\Service\AuditLogService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class UserManagementService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private AuditLogService $auditLogService
    ) {}

    public function getUsersForUnit(User $currentUser): array
    {
        if (!$currentUser->hasPermission('manage_users')) {
            throw new AccessDeniedException('Insufficient permissions to manage users');
        }

        $users = $this->entityManager->getRepository(User::class)
            ->findBy(['unit' => $currentUser->getUnit()]);

        $userData = [];
        foreach ($users as $user) {
            $userData[] = [
                'id' => $user->getId()->toString(),
                'username' => $user->getUsername(),
                'email' => $user->getEmail(),
                'permissions' => $user->getPermissions(),
                'createdAt' => $user->getCreatedAt()->format('Y-m-d H:i:s'),
                'isActive' => true // Users don't have an isActive field yet, assuming true
            ];
        }

        return $userData;
    }

    public function createUser(User $currentUser, string $email, string $password, string $username, ?array $permissions = null): User
    {
        if (!$currentUser->hasPermission('manage_users')) {
            throw new AccessDeniedException('Insufficient permissions to manage users');
        }

        $user = new User();
        $user->setEmail($email);
        $user->setUsername($username);
        $user->setUnit($currentUser->getUnit());

        $hashedPassword = $this->passwordHasher->hashPassword($user, $password);
        $user->setPassword($hashedPassword);

        if ($permissions && is_array($permissions)) {
            $user->setPermissions($permissions);
        }

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    public function updateUser(User $currentUser, string $userId, array $data): void
    {
        if (!$currentUser->hasPermission('manage_users')) {
            throw new AccessDeniedException('Insufficient permissions to manage users');
        }

        $user = $this->getUserForUnit($currentUser, $userId);

        if (isset($data['username'])) {
            $user->setUsername($data['username']);
        }

        if (isset($data['email'])) {
            $user->setEmail($data['email']);
        }

        if (isset($data['password']) && !empty($data['password'])) {
            $hashedPassword = $this->passwordHasher->hashPassword($user, $data['password']);
            $user->setPassword($hashedPassword);
        }

        if (isset($data['permissions']) && is_array($data['permissions'])) {
            $user->setPermissions($data['permissions']);
        }

        $this->entityManager->flush();
    }

    public function deleteUser(User $currentUser, string $userId): void
    {
        if (!$currentUser->hasPermission('manage_users')) {
            throw new AccessDeniedException('Insufficient permissions to manage users');
        }

        $user = $this->getUserForUnit($currentUser, $userId);

        // Prevent users from deleting themselves
        if ($user->getId()->equals($currentUser->getId())) {
            throw new \DomainException('Cannot delete your own account');
        }

        $this->entityManager->remove($user);
        $this->entityManager->flush();
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        // Verify current password
        if (!$this->passwordHasher->isPasswordValid($user, $currentPassword)) {
            throw new \InvalidArgumentException('Current password is incorrect');
        }

        // Validate new password
        if (strlen($newPassword) < 8) {
            throw new \InvalidArgumentException('New password must be at least 8 characters long');
        }

        // Hash and save new password
        $hashedPassword = $this->passwordHasher->hashPassword($user, $newPassword);
        $user->setPassword($hashedPassword);

        $this->entityManager->flush();
    }

    public function getUserDetails(User $currentUser, string $userId): array
    {
        $user = $this->getUserForUnit($currentUser, $userId);

        // Users can view their own profile, or manage_users permission needed
        if (!$user->getId()->equals($currentUser->getId()) && !$currentUser->hasPermission('manage_users')) {
            throw new AccessDeniedException('Insufficient permissions to view user details');
        }

        return [
            'id' => $user->getId()->toString(),
            'username' => $user->getUsername(),
            'email' => $user->getEmail(),
            'permissions' => $user->getPermissions(),
            'createdAt' => $user->getCreatedAt()->format('Y-m-d H:i:s'),
            'unit' => [
                'id' => $user->getUnit()->getId()->toString(),
                'name' => $user->getUnit()->getName()
            ]
        ];
    }

    private function getUserForUnit(User $currentUser, string $userId): User
    {
        $user = $this->entityManager->getRepository(User::class)
            ->findOneBy(['id' => $userId, 'unit' => $currentUser->getUnit()]);

        if (!$user) {
            throw new \InvalidArgumentException('User not found');
        }

        return $user;
    }
}