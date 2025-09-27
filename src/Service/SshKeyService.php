<?php

namespace Shellock\Service;

use Shellock\DTO\SshKeyResponse;
use Shellock\Entity\Server;
use Shellock\Entity\SshKey;
use Shellock\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Uid\Uuid;

class SshKeyService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator
    ) {}

    /**
     * @return SshKeyResponse[]
     */
    public function getUserSshKeys(User $user): array
    {
        $keys = [];
        foreach ($user->getSshKeys() as $sshKey) {
            $keys[] = SshKeyResponse::fromSshKey($sshKey);
        }
        return $keys;
    }

    public function addSshKey(User $user, string $name, string $publicKey, ?string $comment = null): SshKeyResponse
    {
        // Validate public key format
        $this->validatePublicKey($publicKey);

        // Check for duplicate keys
        $existingKey = $this->entityManager->getRepository(SshKey::class)
            ->findOneBy(['publicKey' => $publicKey, 'user' => $user]);

        if ($existingKey) {
            throw new \DomainException('SSH key already exists');
        }

        $sshKey = new SshKey();
        $sshKey->setName($name);
        $sshKey->setPublicKey($publicKey);
        $sshKey->setUser($user);

        if ($comment) {
            $sshKey->setComment($comment);
        }

        // Validate entity
        $errors = $this->validator->validate($sshKey);
        if (count($errors) > 0) {
            throw new \InvalidArgumentException('Validation failed: ' . (string) $errors);
        }

        $this->entityManager->persist($sshKey);
        $this->entityManager->flush();

        return SshKeyResponse::fromSshKey($sshKey);
    }

    public function deleteSshKey(User $user, string $keyId): void
    {
        $sshKey = $this->entityManager->getRepository(SshKey::class)
            ->findOneBy(['id' => $keyId, 'user' => $user]);

        if (!$sshKey) {
            throw new \InvalidArgumentException('SSH key not found');
        }

        $this->entityManager->remove($sshKey);
        $this->entityManager->flush();
    }

    public function toggleSshKey(User $user, string $keyId): SshKeyResponse
    {
        $sshKey = $this->entityManager->getRepository(SshKey::class)
            ->findOneBy(['id' => $keyId, 'user' => $user]);

        if (!$sshKey) {
            throw new \InvalidArgumentException('SSH key not found');
        }

        $sshKey->setIsActive(!$sshKey->isActive());
        $this->entityManager->flush();

        return SshKeyResponse::fromSshKey($sshKey);
    }

    /**
     * @return string[]
     */
    public function getKeysForServerUser(string $serverId, string $username): array
    {
        // Find server by ID
        try {
            $uuid = Uuid::fromString($serverId);
            $server = $this->entityManager->getRepository(Server::class)->find($uuid);
        } catch (\InvalidArgumentException $e) {
            throw new \InvalidArgumentException('Invalid server ID format');
        }

        if (!$server || !$server->isRegistered()) {
            throw new \InvalidArgumentException('Server not found or not registered');
        }

        // Update last seen
        $server->setLastSeen(new \DateTime());

        // Find server user
        $serverUser = null;
        foreach ($server->getServerUsers() as $su) {
            if ($su->getUsername() === $username && $su->isActive()) {
                $serverUser = $su;
                break;
            }
        }

        if (!$serverUser) {
            $this->entityManager->flush(); // Save last seen update
            return [];
        }

        $keys = [];

        // Get keys from allowed users
        foreach ($serverUser->getAllowedUsers() as $user) {
            if (!$user->isActive()) {
                continue;
            }

            foreach ($user->getSshKeys() as $sshKey) {
                if ($sshKey->isActive()) {
                    $keyContent = $sshKey->getPublicKey();
                    if (!in_array($keyContent, $keys)) {
                        $keys[] = $keyContent;
                    }

                    // Update last used
                    $sshKey->setLastUsed(new \DateTime());
                }
            }
        }

        // Get keys from users with server group access
        foreach ($server->getServerGroups() as $serverGroup) {
            foreach ($serverGroup->getUsers() as $user) {
                if (!$user->isActive()) {
                    continue;
                }

                foreach ($user->getSshKeys() as $sshKey) {
                    if ($sshKey->isActive()) {
                        $keyContent = $sshKey->getPublicKey();

                        // Avoid duplicates
                        if (!in_array($keyContent, $keys)) {
                            $keys[] = $keyContent;

                            // Update last used
                            $sshKey->setLastUsed(new \DateTime());
                        }
                    }
                }
            }
        }

        $this->entityManager->flush();

        return $keys;
    }

    private function validatePublicKey(string $publicKey): void
    {
        $publicKey = trim($publicKey);
        $keyParts = explode(' ', $publicKey);

        if (count($keyParts) < 2) {
            throw new \InvalidArgumentException('Invalid public key format');
        }

        $allowedTypes = [
            'ssh-rsa',
            'ssh-ed25519',
            'ssh-dss',
            'ecdsa-sha2-nistp256',
            'ecdsa-sha2-nistp384',
            'ecdsa-sha2-nistp521'
        ];

        if (!in_array($keyParts[0], $allowedTypes)) {
            throw new \InvalidArgumentException('Unsupported key type: ' . $keyParts[0]);
        }

        // Validate base64 encoding of key data
        $keyData = $keyParts[1];
        if (!base64_decode($keyData, true)) {
            throw new \InvalidArgumentException('Invalid key data encoding');
        }
    }
}