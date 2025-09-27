<?php

namespace Shellock\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'audit_logs')]
#[ORM\Index(name: 'idx_audit_unit', columns: ['unit_id'])]
#[ORM\Index(name: 'idx_audit_user', columns: ['user_id'])]
#[ORM\Index(name: 'idx_audit_action', columns: ['action'])]
#[ORM\Index(name: 'idx_audit_resource', columns: ['resource_type', 'resource_id'])]
#[ORM\Index(name: 'idx_audit_timestamp', columns: ['timestamp'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Unit::class, inversedBy: 'auditLogs')]
    #[ORM\JoinColumn(nullable: false)]
    private Unit $unit;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $user = null;

    #[ORM\Column(type: 'string', length: 50)]
    private string $action;

    #[ORM\Column(type: 'string', length: 50)]
    private string $resourceType;

    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?Uuid $resourceId = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $resourceName = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $oldValues = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $newValues = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $timestamp;

    #[ORM\Column(type: 'string', length: 20)]
    private string $severity = 'info';

    public function __construct()
    {
        $this->id = Uuid::v4();
        $this->timestamp = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUnit(): Unit
    {
        return $this->unit;
    }

    public function setUnit(Unit $unit): self
    {
        $this->unit = $unit;
        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;
        return $this;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function setAction(string $action): self
    {
        $this->action = $action;
        return $this;
    }

    public function getResourceType(): string
    {
        return $this->resourceType;
    }

    public function setResourceType(string $resourceType): self
    {
        $this->resourceType = $resourceType;
        return $this;
    }

    public function getResourceId(): ?Uuid
    {
        return $this->resourceId;
    }

    public function setResourceId(?Uuid $resourceId): self
    {
        $this->resourceId = $resourceId;
        return $this;
    }

    public function getResourceName(): ?string
    {
        return $this->resourceName;
    }

    public function setResourceName(?string $resourceName): self
    {
        $this->resourceName = $resourceName;
        return $this;
    }

    public function getOldValues(): ?array
    {
        return $this->oldValues;
    }

    public function setOldValues(?array $oldValues): self
    {
        $this->oldValues = $oldValues;
        return $this;
    }

    public function getNewValues(): ?array
    {
        return $this->newValues;
    }

    public function setNewValues(?array $newValues): self
    {
        $this->newValues = $newValues;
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

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): self
    {
        $this->ipAddress = $ipAddress;
        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): self
    {
        $this->userAgent = $userAgent;
        return $this;
    }

    public function getTimestamp(): \DateTimeImmutable
    {
        return $this->timestamp;
    }

    public function setTimestamp(\DateTimeImmutable $timestamp): self
    {
        $this->timestamp = $timestamp;
        return $this;
    }

    public function getSeverity(): string
    {
        return $this->severity;
    }

    public function setSeverity(string $severity): self
    {
        // Validate severity levels
        $validSeverities = ['low', 'info', 'warning', 'high', 'critical'];
        if (!in_array($severity, $validSeverities)) {
            throw new \InvalidArgumentException('Invalid severity level');
        }

        $this->severity = $severity;
        return $this;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id->toString(),
            'unitId' => $this->unit->getId()->toString(),
            'userId' => $this->user?->getId()->toString(),
            'username' => $this->user?->getUsername(),
            'action' => $this->action,
            'resourceType' => $this->resourceType,
            'resourceId' => $this->resourceId?->toString(),
            'resourceName' => $this->resourceName,
            'oldValues' => $this->oldValues,
            'newValues' => $this->newValues,
            'description' => $this->description,
            'ipAddress' => $this->ipAddress,
            'userAgent' => $this->userAgent,
            'timestamp' => $this->timestamp->format('Y-m-d H:i:s'),
            'severity' => $this->severity,
        ];
    }
}
