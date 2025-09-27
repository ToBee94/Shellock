<?php

namespace Shellock\Service;

use Shellock\Entity\AuditLog;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Uuid;

class AuditLogService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RequestStack $requestStack
    ) {}

    public function log(
        string $action,
        string $resourceType,
        Unit $unit,
        ?User $user = null,
        ?Uuid $resourceId = null,
        ?string $resourceName = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        string $severity = 'info'
    ): AuditLog {
        $auditLog = new AuditLog();
        $auditLog->setAction($action);
        $auditLog->setResourceType($resourceType);
        $auditLog->setUnit($unit);
        $auditLog->setUser($user);
        $auditLog->setResourceId($resourceId);
        $auditLog->setResourceName($resourceName);
        $auditLog->setOldValues($oldValues);
        $auditLog->setNewValues($newValues);
        $auditLog->setDescription($description);
        $auditLog->setSeverity($severity);

        // Capture request information if available
        $request = $this->requestStack->getCurrentRequest();
        if ($request) {
            $auditLog->setIpAddress($request->getClientIp());
            $auditLog->setUserAgent($request->headers->get('User-Agent'));
        }

        $this->entityManager->persist($auditLog);
        $this->entityManager->flush();

        return $auditLog;
    }

    public function logUserAction(
        User $user,
        string $action,
        string $resourceType,
        ?Uuid $resourceId = null,
        ?string $resourceName = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        string $severity = 'info'
    ): AuditLog {
        return $this->log(
            $action,
            $resourceType,
            $user->getUnit(),
            $user,
            $resourceId,
            $resourceName,
            $oldValues,
            $newValues,
            $description,
            $severity
        );
    }

    public function logSystemAction(
        Unit $unit,
        string $action,
        string $resourceType,
        ?Uuid $resourceId = null,
        ?string $resourceName = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        string $severity = 'info'
    ): AuditLog {
        return $this->log(
            $action,
            $resourceType,
            $unit,
            null,
            $resourceId,
            $resourceName,
            $oldValues,
            $newValues,
            $description,
            $severity
        );
    }

    public function getAuditLogs(
        User $currentUser,
        int $limit = 100,
        int $offset = 0,
        ?string $action = null,
        ?string $resourceType = null,
        ?string $userId = null,
        ?\DateTimeInterface $startDate = null,
        ?\DateTimeInterface $endDate = null,
        ?string $severity = null
    ): array {
        if (!$currentUser->hasPermission('view_audit_logs')) {
            throw new AccessDeniedException('Insufficient permissions to view audit logs');
        }

        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
           ->from(AuditLog::class, 'a')
           ->join('a.unit', 'u')
           ->where('u.id = :unitId')
           ->setParameter('unitId', $currentUser->getUnit()->getId(), UuidType::NAME)
           ->orderBy('a.timestamp', 'DESC')
           ->setMaxResults($limit)
           ->setFirstResult($offset);

        if (isset($action) === true) {
            $qb->andWhere('a.action = :action')
               ->setParameter('action', $action);
        }

        if (isset($resourceType) === true) {
            $qb->andWhere('a.resourceType = :resourceType')
               ->setParameter('resourceType', $resourceType);
        }

        if (isset($userId) === true) {
            $qb->andWhere('a.user = :userId')
               ->setParameter('userId', $userId);
        }

        if (isset($startDate) === true) {
            $qb->andWhere('a.timestamp >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if (isset($endDate) === true) {
            $qb->andWhere('a.timestamp <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        if (isset($severity) === true) {
            $qb->andWhere('a.severity = :severity')
               ->setParameter('severity', $severity);
        }

        $auditLogs = $qb->getQuery()->getResult();

        return array_map(fn(AuditLog $log) => $log->toArray(), $auditLogs);
    }

    public function getAuditLogCount(
        User $currentUser,
        ?string $action = null,
        ?string $resourceType = null,
        ?string $userId = null,
        ?\DateTimeInterface $startDate = null,
        ?\DateTimeInterface $endDate = null,
        ?string $severity = null
    ): int {
        if (!$currentUser->hasPermission('view_audit_logs')) {
            throw new AccessDeniedException('Insufficient permissions to view audit logs');
        }

        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('COUNT(a.id)')
           ->from(AuditLog::class, 'a')
           ->join('a.unit', 'u')
           ->where('u.id = :unitId')
           ->setParameter('unitId', $currentUser->getUnit()->getId(), UuidType::NAME);

        if ($action) {
            $qb->andWhere('a.action = :action')
               ->setParameter('action', $action);
        }

        if ($resourceType) {
            $qb->andWhere('a.resourceType = :resourceType')
               ->setParameter('resourceType', $resourceType);
        }

        if ($userId) {
            $qb->andWhere('a.user = :userId')
               ->setParameter('userId', $userId);
        }

        if ($startDate) {
            $qb->andWhere('a.timestamp >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if ($endDate) {
            $qb->andWhere('a.timestamp <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        if ($severity) {
            $qb->andWhere('a.severity = :severity')
               ->setParameter('severity', $severity);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function getAuditLogById(User $currentUser, string $auditLogId): array
    {
        if (!$currentUser->hasPermission('view_audit_logs')) {
            throw new AccessDeniedException('Insufficient permissions to view audit logs');
        }

        $auditLog = $this->entityManager->getRepository(AuditLog::class)
            ->findOneBy(['id' => $auditLogId, 'unit' => $currentUser->getUnit()]);

        if (!$auditLog) {
            throw new \InvalidArgumentException('Audit log not found');
        }

        return $auditLog->toArray();
    }

    public function getAvailableActions(User $currentUser): array
    {
        if (!$currentUser->hasPermission('view_audit_logs')) {
            throw new AccessDeniedException('Insufficient permissions to view audit logs');
        }

        $qb = $this->entityManager->createQueryBuilder();
        $actions = $qb->select('DISTINCT a.action')
                     ->from(AuditLog::class, 'a')
                     ->join('a.unit', 'u')
                     ->where('u.id = :unitId')
                     ->setParameter('unitId', $currentUser->getUnit()->getId(), UuidType::NAME)
                     ->getQuery()
                     ->getResult();

        if (empty($actions)) {
            return [];
        }

        return array_column($actions, 'action');
    }

    public function getAvailableResourceTypes(User $currentUser): array
    {
        if (!$currentUser->hasPermission('view_audit_logs')) {
            throw new AccessDeniedException('Insufficient permissions to view audit logs');
        }

        $qb = $this->entityManager->createQueryBuilder();
        $resourceTypes = $qb->select('DISTINCT a.resourceType')
                           ->from(AuditLog::class, 'a')
                           ->join('a.unit', 'u')
                           ->where('u.id = :unitId')
                           ->setParameter('unitId', $currentUser->getUnit()->getId(), UuidType::NAME)
                           ->getQuery()
                           ->getResult();

        if (empty($resourceTypes)) {
            return [];
        }

        return array_column($resourceTypes, 'resourceType');
    }

    public function cleanupOldLogs(int $daysToKeep = 365): int
    {
        $cutoffDate = new \DateTimeImmutable('-' . $daysToKeep . ' days');

        $qb = $this->entityManager->createQueryBuilder();
        $deletedCount = $qb->delete(AuditLog::class, 'a')
                          ->where('a.timestamp < :cutoffDate')
                          ->setParameter('cutoffDate', $cutoffDate)
                          ->getQuery()
                          ->execute();

        return $deletedCount;
    }

    // Helper methods for common audit actions
    public function logServerCreated(User $user, Uuid $serverId, string $hostname): AuditLog
    {
        return $this->logUserAction(
            $user,
            'server_created',
            'server',
            $serverId,
            $hostname,
            null,
            ['hostname' => $hostname],
            "Server '{$hostname}' was created",
            'info'
        );
    }

    public function logServerDeleted(User $user, Uuid $serverId, string $hostname): AuditLog
    {
        return $this->logUserAction(
            $user,
            'server_deleted',
            'server',
            $serverId,
            $hostname,
            ['hostname' => $hostname],
            null,
            "Server '{$hostname}' was deleted",
            'warning'
        );
    }

    public function logServerUserCreated(User $user, Uuid $serverId, string $serverName, Uuid $serverUserId, string $username): AuditLog
    {
        return $this->logUserAction(
            $user,
            'server_user_created',
            'server_user',
            $serverUserId,
            $username,
            null,
            ['username' => $username, 'server' => $serverName],
            "Server user '{$username}' was created on server '{$serverName}'",
            'info'
        );
    }

    public function logServerUserDeleted(User $user, Uuid $serverId, string $serverName, Uuid $serverUserId, string $username): AuditLog
    {
        return $this->logUserAction(
            $user,
            'server_user_deleted',
            'server_user',
            $serverUserId,
            $username,
            ['username' => $username, 'server' => $serverName],
            null,
            "Server user '{$username}' was deleted from server '{$serverName}'",
            'warning'
        );
    }

    public function logUserCreated(User $creator, Uuid $newUserId, string $newUserEmail): AuditLog
    {
        return $this->logUserAction(
            $creator,
            'user_created',
            'user',
            $newUserId,
            $newUserEmail,
            null,
            ['email' => $newUserEmail],
            "User '{$newUserEmail}' was created",
            'info'
        );
    }

    public function logUserDeleted(User $deleter, Uuid $deletedUserId, string $deletedUserEmail): AuditLog
    {
        return $this->logUserAction(
            $deleter,
            'user_deleted',
            'user',
            $deletedUserId,
            $deletedUserEmail,
            ['email' => $deletedUserEmail],
            null,
            "User '{$deletedUserEmail}' was deleted",
            'high'
        );
    }

    public function logSshKeyCreated(User $user, Uuid $keyId, string $keyName): AuditLog
    {
        return $this->logUserAction(
            $user,
            'ssh_key_created',
            'ssh_key',
            $keyId,
            $keyName,
            null,
            ['name' => $keyName],
            "SSH key '{$keyName}' was created",
            'info'
        );
    }

    public function logSshKeyDeleted(User $user, Uuid $keyId, string $keyName): AuditLog
    {
        return $this->logUserAction(
            $user,
            'ssh_key_deleted',
            'ssh_key',
            $keyId,
            $keyName,
            ['name' => $keyName],
            null,
            "SSH key '{$keyName}' was deleted",
            'info'
        );
    }

    public function logAccessGranted(User $user, Uuid $serverId, string $serverName, string $targetUsername): AuditLog
    {
        return $this->logUserAction(
            $user,
            'access_granted',
            'server_access',
            $serverId,
            $serverName,
            null,
            ['target_user' => $targetUsername, 'server' => $serverName],
            "Access granted to user '{$targetUsername}' for server '{$serverName}'",
            'info'
        );
    }

    public function logAccessRevoked(User $user, Uuid $serverId, string $serverName, string $targetUsername): AuditLog
    {
        return $this->logUserAction(
            $user,
            'access_revoked',
            'server_access',
            $serverId,
            $serverName,
            ['target_user' => $targetUsername, 'server' => $serverName],
            null,
            "Access revoked for user '{$targetUsername}' from server '{$serverName}'",
            'warning'
        );
    }

    public function logLoginAttempt(Unit $unit, ?User $user, string $email, bool $successful, string $ipAddress): AuditLog
    {
        $action = $successful ? 'login_success' : 'login_failed';
        $severity = $successful ? 'info' : 'warning';
        $description = $successful
            ? "Successful login for user '{$email}'"
            : "Failed login attempt for user '{$email}'";

        $auditLog = new AuditLog();
        $auditLog->setAction($action)
                 ->setResourceType('authentication')
                 ->setUnit($unit)
                 ->setUser($user)
                 ->setResourceName($email)
                 ->setDescription($description)
                 ->setSeverity($severity)
                 ->setIpAddress($ipAddress);

        $this->entityManager->persist($auditLog);
        $this->entityManager->flush();

        return $auditLog;
    }
}
