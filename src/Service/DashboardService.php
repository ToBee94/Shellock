<?php

namespace Shellock\Service;

use Shellock\Entity\User;
use Shellock\Entity\Server;
use Shellock\Entity\SshKey;
use Doctrine\ORM\EntityManagerInterface;

class DashboardService
{
    public function __construct(
        private EntityManagerInterface $entityManager
    ) {}

    public function getStatistics(User $user): array
    {
        $userRepository = $this->entityManager->getRepository(User::class);
        $serverRepository = $this->entityManager->getRepository(Server::class);
        $sshKeyRepository = $this->entityManager->getRepository(SshKey::class);

        // Count SSH keys for all users in the unit
        $unitUsers = $userRepository->findBy(['unit' => $user->getUnit()]);
        $totalSshKeys = 0;
        foreach ($unitUsers as $unitUser) {
            $totalSshKeys += $sshKeyRepository->count(['user' => $unitUser]);
        }

        return [
            'total_users' => $userRepository->count(['unit' => $user->getUnit()]),
            'total_ssh_keys' => $totalSshKeys,
            'total_servers' => $serverRepository->count(['unit' => $user->getUnit()]),
            'active_sessions' => 1, // Current user session
        ];
    }

}