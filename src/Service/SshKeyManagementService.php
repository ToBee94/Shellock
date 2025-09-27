<?php

namespace Shellock\Service;

use Shellock\DTO\SshKeyResponse;
use Shellock\Entity\User;
use Shellock\Entity\SshKey;
use Shellock\Service\SshKeyService;
use Doctrine\ORM\EntityManagerInterface;

class SshKeyManagementService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SshKeyService $sshKeyService
    ) {}

    public function getUserSshKeys(User $user): array
    {
        return $this->sshKeyService->getUserSshKeys($user);
    }

    public function addSshKey(User $user, string $name, string $publicKey, ?string $comment = null): SshKeyResponse
    {
        return $this->sshKeyService->addSshKey($user, $name, $publicKey, $comment);
    }

    public function deleteSshKey(User $user, string $keyId): void
    {
        $this->sshKeyService->deleteSshKey($user, $keyId);
    }

    public function toggleSshKey(User $user, string $keyId): SshKeyResponse
    {
        return $this->sshKeyService->toggleSshKey($user, $keyId);
    }

    public function getKeysForServerUser(string $serverId, string $username): array
    {
        return $this->sshKeyService->getKeysForServerUser($serverId, $username);
    }

    public function getKeyStatistics(User $user): array
    {
        $keys = $this->entityManager->getRepository(SshKey::class)
            ->findBy(['user' => $user]);

        $stats = [
            'total' => count($keys),
            'active' => 0,
            'inactive' => 0,
            'types' => []
        ];

        foreach ($keys as $key) {
            if ($key->isActive()) {
                $stats['active']++;
            } else {
                $stats['inactive']++;
            }

            $type = $this->extractKeyType($key->getPublicKey());
            if (!isset($stats['types'][$type])) {
                $stats['types'][$type] = 0;
            }
            $stats['types'][$type]++;
        }

        return $stats;
    }

    private function extractKeyType(string $publicKey): string
    {
        $parts = explode(' ', trim($publicKey));
        if (count($parts) >= 1) {
            return $parts[0];
        }
        return 'unknown';
    }
}