<?php

namespace Shellock\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'servers')]
class Server
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $id = null;

    #[ORM\Column(type: 'string', length: 255)]
    private ?string $hostname = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 36, unique: true)]
    private ?string $registrationCode = null;

    #[ORM\Column(type: 'boolean')]
    private bool $isRegistered = false;

    #[ORM\Column(type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastSeen = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $registeredAt = null;

    #[ORM\ManyToOne(targetEntity: Unit::class, inversedBy: 'servers')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Unit $unit = null;

    #[ORM\ManyToMany(targetEntity: User::class, mappedBy: 'serverAccess')]
    private Collection $users;

    #[ORM\OneToMany(mappedBy: 'server', targetEntity: ServerUser::class)]
    private Collection $serverUsers;

    #[ORM\ManyToMany(targetEntity: ServerGroup::class, mappedBy: 'servers')]
    private Collection $serverGroups;

    public function __construct()
    {
        $this->id = Uuid::v4();
        $this->createdAt = new \DateTime();
        $this->registrationCode = Uuid::v4()->toString();
        $this->users = new ArrayCollection();
        $this->serverUsers = new ArrayCollection();
        $this->serverGroups = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getHostname(): ?string
    {
        return $this->hostname;
    }

    public function setHostname(string $hostname): self
    {
        $this->hostname = $hostname;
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

    public function getRegistrationCode(): ?string
    {
        return $this->registrationCode;
    }

    public function setRegistrationCode(string $registrationCode): self
    {
        $this->registrationCode = $registrationCode;
        return $this;
    }

    public function isRegistered(): bool
    {
        return $this->isRegistered;
    }

    public function setIsRegistered(bool $isRegistered): self
    {
        $this->isRegistered = $isRegistered;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getLastSeen(): ?\DateTimeInterface
    {
        return $this->lastSeen;
    }

    public function setLastSeen(?\DateTimeInterface $lastSeen): self
    {
        $this->lastSeen = $lastSeen;
        return $this;
    }

    public function getRegisteredAt(): ?\DateTimeInterface
    {
        return $this->registeredAt;
    }

    public function setRegisteredAt(?\DateTimeInterface $registeredAt): self
    {
        $this->registeredAt = $registeredAt;
        return $this;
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

    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function addUser(User $user): self
    {
        if (!$this->users->contains($user)) {
            $this->users[] = $user;
            $user->addServerAccess($this);
        }
        return $this;
    }

    public function removeUser(User $user): self
    {
        if ($this->users->removeElement($user)) {
            $user->removeServerAccess($this);
        }
        return $this;
    }

    public function getServerUsers(): Collection
    {
        return $this->serverUsers;
    }

    public function addServerUser(ServerUser $serverUser): self
    {
        if (!$this->serverUsers->contains($serverUser)) {
            $this->serverUsers[] = $serverUser;
            $serverUser->setServer($this);
        }
        return $this;
    }

    public function removeServerUser(ServerUser $serverUser): self
    {
        if ($this->serverUsers->removeElement($serverUser)) {
            if ($serverUser->getServer() === $this) {
                $serverUser->setServer(null);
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
            $serverGroup->addServer($this);
        }
        return $this;
    }

    public function removeServerGroup(ServerGroup $serverGroup): self
    {
        if ($this->serverGroups->removeElement($serverGroup)) {
            $serverGroup->removeServer($this);
        }
        return $this;
    }
}