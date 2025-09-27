<?php

namespace Shellock\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'users')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $id = null;

    #[ORM\Column(type: 'string', length: 180, unique: true)]
    private ?string $email = null;

    #[ORM\Column(type: 'string', length: 255)]
    private ?string $username = null;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(type: 'string')]
    private ?string $password = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isActive = true;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\ManyToOne(targetEntity: Unit::class, inversedBy: 'users')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Unit $unit = null;

    #[ORM\OneToMany(mappedBy: 'user', targetEntity: SshKey::class)]
    private Collection $sshKeys;

    #[ORM\ManyToMany(targetEntity: Server::class, inversedBy: 'users')]
    #[ORM\JoinTable(name: 'user_server_access')]
    private Collection $serverAccess;

    #[ORM\ManyToMany(targetEntity: ServerGroup::class, inversedBy: 'users')]
    #[ORM\JoinTable(name: 'user_server_group_access')]
    private Collection $serverGroupAccess;

    #[ORM\Column(type: 'json')]
    private array $permissions = [];

    public function __construct()
    {
        $this->id = Uuid::v4();
        $this->createdAt = new \DateTime();
        $this->sshKeys = new ArrayCollection();
        $this->serverAccess = new ArrayCollection();
        $this->serverGroupAccess = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = $email;
        return $this;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;
        return $this;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';
        return array_unique($roles);
    }

    public function setRoles(array $roles): self
    {
        $this->roles = $roles;
        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;
        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getUnit(): ?Unit
    {
        return $this->unit;
    }

    public function setUnit(?Unit $unit): self
    {
        $this->unit = $unit;
        return $this;
    }

    public function getSshKeys(): Collection
    {
        return $this->sshKeys;
    }

    public function addSshKey(SshKey $sshKey): self
    {
        if (!$this->sshKeys->contains($sshKey)) {
            $this->sshKeys[] = $sshKey;
            $sshKey->setUser($this);
        }
        return $this;
    }

    public function removeSshKey(SshKey $sshKey): self
    {
        if ($this->sshKeys->removeElement($sshKey)) {
            if ($sshKey->getUser() === $this) {
                $sshKey->setUser(null);
            }
        }
        return $this;
    }

    public function getServerAccess(): Collection
    {
        return $this->serverAccess;
    }

    public function addServerAccess(Server $server): self
    {
        if (!$this->serverAccess->contains($server)) {
            $this->serverAccess[] = $server;
        }
        return $this;
    }

    public function removeServerAccess(Server $server): self
    {
        $this->serverAccess->removeElement($server);
        return $this;
    }

    public function getServerGroupAccess(): Collection
    {
        return $this->serverGroupAccess;
    }

    public function addServerGroupAccess(ServerGroup $serverGroup): self
    {
        if (!$this->serverGroupAccess->contains($serverGroup)) {
            $this->serverGroupAccess[] = $serverGroup;
        }
        return $this;
    }

    public function removeServerGroupAccess(ServerGroup $serverGroup): self
    {
        $this->serverGroupAccess->removeElement($serverGroup);
        return $this;
    }

    public function getPermissions(): array
    {
        return $this->permissions;
    }

    public function setPermissions(array $permissions): self
    {
        $this->permissions = $permissions;
        return $this;
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions);
    }

    public function eraseCredentials(): void
    {
    }
}
