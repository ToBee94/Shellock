<?php

namespace Shellock\DTO;

use Shellock\Entity\User;
use JsonSerializable;

class UserProfileResponse implements JsonSerializable
{
    public function __construct(
        private string $id,
        private string $email,
        private string $username,
        private array $roles,
        private array $permissions,
        private UnitSummary $unit,
        private int $sshKeyCount
    ) {}

    public static function fromUser(User $user): self
    {
        return new self(
            $user->getId()->toString(),
            $user->getEmail(),
            $user->getUsername(),
            $user->getRoles(),
            $user->getPermissions(),
            UnitSummary::fromUnit($user->getUnit()),
            $user->getSshKeys()->count()
        );
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'username' => $this->username,
            'roles' => $this->roles,
            'permissions' => $this->permissions,
            'unit' => $this->unit,
            'sshKeyCount' => $this->sshKeyCount
        ];
    }
}