<?php

namespace Shellock\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'units')]
class Unit
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $id = null;

    #[ORM\Column(type: 'string', length: 255)]
    private ?string $name = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\OneToMany(mappedBy: 'unit', targetEntity: User::class)]
    private Collection $users;

    #[ORM\OneToMany(mappedBy: 'unit', targetEntity: Server::class)]
    private Collection $servers;

    #[ORM\OneToMany(mappedBy: 'unit', targetEntity: ServerGroup::class)]
    private Collection $serverGroups;

    #[ORM\OneToMany(mappedBy: 'unit', targetEntity: AuditLog::class)]
    private Collection $auditLogs;

    public function __construct()
    {
        $this->id = Uuid::v4();
        $this->createdAt = new \DateTime();
        $this->users = new ArrayCollection();
        $this->servers = new ArrayCollection();
        $this->serverGroups = new ArrayCollection();
        $this->auditLogs = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function addUser(User $user): self
    {
        if (!$this->users->contains($user)) {
            $this->users[] = $user;
            $user->setUnit($this);
        }
        return $this;
    }

    public function removeUser(User $user): self
    {
        if ($this->users->removeElement($user)) {
            if ($user->getUnit() === $this) {
                $user->setUnit(null);
            }
        }
        return $this;
    }

    public function getServers(): Collection
    {
        return $this->servers;
    }

    public function addServer(Server $server): self
    {
        if (!$this->servers->contains($server)) {
            $this->servers[] = $server;
            $server->setUnit($this);
        }
        return $this;
    }

    public function removeServer(Server $server): self
    {
        if ($this->servers->removeElement($server)) {
            if ($server->getUnit() === $this) {
                $server->setUnit(null);
            }
        }
        return $this;
    }

    public function getServerGroups(): Collection
    {
        return $this->serverGroups;
    }

    public function addServerGroup(ServerGroup $serverGroup): self
    {
        if (!$this->serverGroups->contains($serverGroup)) {
            $this->serverGroups[] = $serverGroup;
            $serverGroup->setUnit($this);
        }
        return $this;
    }

    public function removeServerGroup(ServerGroup $serverGroup): self
    {
        if ($this->serverGroups->removeElement($serverGroup)) {
            if ($serverGroup->getUnit() === $this) {
                $serverGroup->setUnit(null);
            }
        }
        return $this;
    }
}
