<?php

namespace Shellock\DTO;

use Shellock\Entity\SshKey;
use JsonSerializable;

class SshKeyResponse implements JsonSerializable
{
    public function __construct(
        private string $id,
        private string $name,
        private string $keyType,
        private string $fingerprint,
        private string $publicKey,
        private ?string $comment,
        private bool $isActive,
        private string $createdAt,
        private ?string $lastUsed
    ) {}

    public static function fromSshKey(SshKey $sshKey): self
    {
        return new self(
            $sshKey->getId()->toString(),
            $sshKey->getName(),
            $sshKey->getKeyType(),
            $sshKey->getFingerprint(),
            $sshKey->getPublicKey(),
            $sshKey->getComment(),
            $sshKey->isActive(),
            $sshKey->getCreatedAt()->format('Y-m-d H:i:s'),
            $sshKey->getLastUsed()?->format('Y-m-d H:i:s')
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKeyType(): string
    {
        return $this->keyType;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getPublicKey(): string
    {
        return $this->publicKey;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    public function getLastUsed(): ?string
    {
        return $this->lastUsed;
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->keyType, // Frontend expects 'type', not 'keyType'
            'keyType' => $this->keyType,
            'fingerprint' => $this->fingerprint,
            'publicKey' => $this->publicKey,
            'comment' => $this->comment,
            'isActive' => $this->isActive,
            'createdAt' => $this->createdAt,
            'lastUsed' => $this->lastUsed
        ];
    }
}