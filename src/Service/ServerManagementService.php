<?php

namespace Shellock\Service;

use Shellock\Entity\Server;
use Shellock\Entity\ServerUser;
use Shellock\Entity\User;
use Shellock\Service\AuditLogService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class ServerManagementService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AuditLogService $auditLogService
    ) {}

    public function createServer(User $currentUser, string $hostname, ?string $description = null): Server
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        // Check if server already exists
        $existingServer = $this->entityManager->getRepository(Server::class)
            ->findOneBy(['hostname' => $hostname, 'unit' => $currentUser->getUnit()]);

        if ($existingServer) {
            throw new \DomainException('Server with this hostname already exists');
        }

        $server = new Server();
        $server->setHostname($hostname);
        $server->setUnit($currentUser->getUnit());

        if ($description) {
            $server->setDescription($description);
        }

        $this->entityManager->persist($server);
        $this->entityManager->flush();

        // Log server creation
        $this->auditLogService->logServerCreated($currentUser, $server->getId(), $hostname);

        return $server;
    }

    public function getServersForUser(User $user): array
    {
        if (!$user->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to view servers');
        }

        $servers = $this->entityManager->getRepository(Server::class)
            ->findBy(['unit' => $user->getUnit()]);

        $serverData = [];
        foreach ($servers as $server) {
            $serverData[] = [
                'id' => $server->getId()->toString(),
                'hostname' => $server->getHostname(),
                'description' => $server->getDescription(),
                'isRegistered' => $server->isRegistered(),
                'registrationCode' => $server->getRegistrationCode(),
                'createdAt' => $server->getCreatedAt()->format('Y-m-d H:i:s'),
                'lastSeen' => $server->getLastSeen()?->format('Y-m-d H:i:s'),
                'serverUsers' => $server->getServerUsers()->count(),
                'groups' => $server->getServerGroups()->count()
            ];
        }

        return $serverData;
    }

    public function getServerDetails(User $user, string $serverId): array
    {
        $server = $this->getServerForUser($user, $serverId);

        // Build user access list
        $userAccess = [];
        foreach ($server->getServerUsers() as $serverUser) {
            foreach ($serverUser->getAllowedUsers() as $allowedUser) {
                $keyCount = $allowedUser->getSshKeys()->count();

                $userAccess[] = [
                    'userId' => $allowedUser->getId()->toString(),
                    'username' => $allowedUser->getUsername(),
                    'email' => $allowedUser->getEmail(),
                    'serverUsername' => $serverUser->getUsername(),
                    'keyCount' => $keyCount
                ];
            }
        }

        $serverUsers = [];
        foreach ($server->getServerUsers() as $serverUser) {
            $allowedUsers = [];
            foreach ($serverUser->getAllowedUsers() as $allowedUser) {
                $allowedUsers[] = [
                    'id' => $allowedUser->getId()->toString(),
                    'username' => $allowedUser->getUsername(),
                    'email' => $allowedUser->getEmail()
                ];
            }

            $serverUsers[] = [
                'id' => $serverUser->getId()->toString(),
                'username' => $serverUser->getUsername(),
                'description' => $serverUser->getDescription(),
                'isActive' => $serverUser->isActive(),
                'allowedUsers' => $allowedUsers
            ];
        }

        return [
            'server' => [
                'id' => $server->getId()->toString(),
                'hostname' => $server->getHostname(),
                'description' => $server->getDescription(),
                'isRegistered' => $server->isRegistered(),
                'registrationCode' => $server->getRegistrationCode(),
                'createdAt' => $server->getCreatedAt()->format('Y-m-d H:i:s'),
                'lastSeen' => $server->getLastSeen()?->format('Y-m-d H:i:s'),
                'registeredAt' => $server->getRegisteredAt()?->format('Y-m-d H:i:s'),
                'unit' => [
                    'id' => $server->getUnit()->getId()->toString(),
                    'name' => $server->getUnit()->getName()
                ]
            ],
            'serverUsers' => $serverUsers,
            'userAccess' => $userAccess
        ];
    }

    public function addServerUser(User $currentUser, string $serverId, string $username, ?string $description = null): ServerUser
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        $server = $this->getServerForUser($currentUser, $serverId);

        // Check if server user already exists
        foreach ($server->getServerUsers() as $existingUser) {
            if ($existingUser->getUsername() === $username) {
                throw new \DomainException('Server user already exists');
            }
        }

        $serverUser = new ServerUser();
        $serverUser->setUsername($username);
        $serverUser->setServer($server);

        if ($description) {
            $serverUser->setDescription($description);
        }

        $this->entityManager->persist($serverUser);
        $this->entityManager->flush();

        // Log server user creation
        $this->auditLogService->logServerUserCreated(
            $currentUser,
            $server->getId(),
            $server->getHostname(),
            $serverUser->getId(),
            $username
        );

        return $serverUser;
    }

    public function grantUserAccess(User $currentUser, string $serverId, string $serverUserId, string $userId): void
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        $server = $this->getServerForUser($currentUser, $serverId);

        $serverUser = $this->entityManager->getRepository(ServerUser::class)
            ->findOneBy(['id' => $serverUserId, 'server' => $server]);

        if (!$serverUser) {
            throw new \InvalidArgumentException('Server user not found');
        }

        $targetUser = $this->entityManager->getRepository(User::class)
            ->findOneBy(['id' => $userId, 'unit' => $currentUser->getUnit()]);

        if (!$targetUser) {
            throw new \InvalidArgumentException('User not found');
        }

        $serverUser->addAllowedUser($targetUser);
        $this->entityManager->flush();

        // Log access granted
        $this->auditLogService->logAccessGranted(
            $currentUser,
            $server->getId(),
            $server->getHostname(),
            $targetUser->getUsername()
        );
    }

    public function revokeUserAccess(User $currentUser, string $serverId, string $serverUserId, string $userId): void
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        $server = $this->getServerForUser($currentUser, $serverId);

        $serverUser = $this->entityManager->getRepository(ServerUser::class)
            ->findOneBy(['id' => $serverUserId, 'server' => $server]);

        if (!$serverUser) {
            throw new \InvalidArgumentException('Server user not found');
        }

        $targetUser = $this->entityManager->getRepository(User::class)
            ->findOneBy(['id' => $userId, 'unit' => $currentUser->getUnit()]);

        if (!$targetUser) {
            throw new \InvalidArgumentException('User not found');
        }

        $serverUser->removeAllowedUser($targetUser);
        $this->entityManager->flush();

        // Log access revoked
        $this->auditLogService->logAccessRevoked(
            $currentUser,
            $server->getId(),
            $server->getHostname(),
            $targetUser->getUsername()
        );
    }

    public function revokeAllUserAccess(User $currentUser, string $serverId, string $userId): void
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        $server = $this->getServerForUser($currentUser, $serverId);

        $targetUser = $this->entityManager->getRepository(User::class)
            ->findOneBy(['id' => $userId, 'unit' => $currentUser->getUnit()]);

        if (!$targetUser) {
            throw new \InvalidArgumentException('User not found');
        }

        foreach ($server->getServerUsers() as $serverUser) {
            $serverUser->removeAllowedUser($targetUser);
        }

        $this->entityManager->flush();
    }

    public function grantAccess(User $currentUser, string $serverId, string $userId, string $serverUsername): void
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        $server = $this->getServerForUser($currentUser, $serverId);

        $targetUser = $this->entityManager->getRepository(User::class)
            ->findOneBy(['id' => $userId, 'unit' => $currentUser->getUnit()]);

        if (!$targetUser) {
            throw new \InvalidArgumentException('User not found');
        }

        // Check if server user already exists
        $serverUser = null;
        foreach ($server->getServerUsers() as $existingServerUser) {
            if ($existingServerUser->getUsername() === $serverUsername) {
                $serverUser = $existingServerUser;
                break;
            }
        }

        // Create server user if it doesn't exist
        if (!$serverUser) {
            $serverUser = new ServerUser();
            $serverUser->setUsername($serverUsername);
            $serverUser->setServer($server);
            $this->entityManager->persist($serverUser);
        }

        $serverUser->addAllowedUser($targetUser);
        $this->entityManager->flush();
    }

    public function deleteServerUser(User $currentUser, string $serverId, string $serverUserId): void
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        $server = $this->getServerForUser($currentUser, $serverId);

        $serverUser = $this->entityManager->getRepository(ServerUser::class)
            ->findOneBy(['id' => $serverUserId, 'server' => $server]);

        if (!$serverUser) {
            throw new \InvalidArgumentException('Server user not found');
        }

        // Log server user deletion before removing
        $this->auditLogService->logServerUserDeleted(
            $currentUser,
            $server->getId(),
            $server->getHostname(),
            $serverUser->getId(),
            $serverUser->getUsername()
        );

        $this->entityManager->remove($serverUser);
        $this->entityManager->flush();
    }

    public function deleteServer(User $currentUser, string $serverId): void
    {
        if (!$currentUser->hasPermission('manage_servers')) {
            throw new AccessDeniedException('Insufficient permissions to manage servers');
        }

        $server = $this->getServerForUser($currentUser, $serverId);

        // Log server deletion before removing
        $this->auditLogService->logServerDeleted($currentUser, $server->getId(), $server->getHostname());

        // Remove all server users first (cascade will handle the relationships)
        foreach ($server->getServerUsers() as $serverUser) {
            $this->entityManager->remove($serverUser);
        }

        $this->entityManager->remove($server);
        $this->entityManager->flush();
    }

    private function getServerForUser(User $user, string $serverId): Server
    {
        $server = $this->entityManager->getRepository(Server::class)
            ->findOneBy(['id' => $serverId, 'unit' => $user->getUnit()]);

        if (!$server) {
            throw new \InvalidArgumentException('Server not found');
        }

        return $server;
    }
}