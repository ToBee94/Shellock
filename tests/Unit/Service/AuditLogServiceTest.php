<?php

namespace Shellock\Tests\Unit\Service;

use Shellock\Entity\AuditLog;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Service\AuditLogService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Uuid;

#[CoversClass(AuditLogService::class)]
class AuditLogServiceTest extends TestCase
{
    private AuditLogService $service;
    private EntityManagerInterface|MockObject $entityManager;
    private RequestStack|MockObject $requestStack;
    private EntityRepository|MockObject $auditLogRepository;
    private User|MockObject $user;
    private Unit|MockObject $unit;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->requestStack = $this->createMock(RequestStack::class);
        $this->auditLogRepository = $this->createMock(EntityRepository::class);

        $this->entityManager->method('getRepository')
            ->with(AuditLog::class)
            ->willReturn($this->auditLogRepository);

        $this->service = new AuditLogService(
            $this->entityManager,
            $this->requestStack
        );

        $this->unit = $this->createMock(Unit::class);
        $this->user = $this->createMock(User::class);
        $this->user->method('getUnit')->willReturn($this->unit);
    }

    #[Test]
    public function logCreatesAuditLogEntry(): void
    {
        $request = $this->createMock(Request::class);
        $request->method('getClientIp')->willReturn('192.168.1.1');
        $request->headers = $this->createMock(\Symfony\Component\HttpFoundation\HeaderBag::class);
        $request->headers->method('get')->with('User-Agent')->willReturn('Test Browser');

        $this->requestStack->method('getCurrentRequest')->willReturn($request);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $resourceId = Uuid::v4();
        $result = $this->service->log(
            'test_action',
            'test_resource',
            $this->unit,
            $this->user,
            $resourceId,
            'Test Resource',
            ['old' => 'value'],
            ['new' => 'value'],
            'Test description',
            'warning'
        );

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function logUserActionCallsLogWithCorrectParameters(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $resourceId = Uuid::v4();
        $result = $this->service->logUserAction(
            $this->user,
            'user_action',
            'user_resource',
            $resourceId,
            'User Resource',
            ['old' => 'data'],
            ['new' => 'data'],
            'User action description',
            'info'
        );

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function getAuditLogsWithoutPermissionThrowsException(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to view audit logs');

        $this->service->getAuditLogs($this->user);
    }

    #[Test]
    public function getAuditLogsWithPermissionReturnsLogs(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(true);

        $auditLog = $this->createMock(AuditLog::class);
        $auditLog->method('toArray')->willReturn([
            'id' => 'test-id',
            'action' => 'test_action',
            'timestamp' => '2023-01-01 12:00:00'
        ]);

        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn([$auditLog]);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('orderBy')->willReturnSelf();
        $queryBuilder->method('setMaxResults')->willReturnSelf();
        $queryBuilder->method('setFirstResult')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);

        $this->entityManager->method('createQueryBuilder')->willReturn($queryBuilder);

        $result = $this->service->getAuditLogs($this->user);

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertEquals('test-id', $result[0]['id']);
    }

    #[Test]
    public function getAuditLogCountWithoutPermissionThrowsException(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to view audit logs');

        $this->service->getAuditLogCount($this->user);
    }

    #[Test]
    public function getAuditLogCountWithPermissionReturnsCount(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(true);

        $query = $this->createMock(Query::class);
        $query->method('getSingleScalarResult')->willReturn(42);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('join')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);

        $this->entityManager->method('createQueryBuilder')->willReturn($queryBuilder);

        $result = $this->service->getAuditLogCount($this->user);

        $this->assertEquals(42, $result);
    }

    #[Test]
    public function getAuditLogByIdWithoutPermissionThrowsException(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to view audit logs');

        $this->service->getAuditLogById($this->user, 'test-id');
    }

    #[Test]
    public function getAuditLogByIdNotFoundThrowsException(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(true);

        $this->auditLogRepository->method('findOneBy')
            ->with(['id' => 'test-id', 'unit' => $this->unit])
            ->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Audit log not found');

        $this->service->getAuditLogById($this->user, 'test-id');
    }

    #[Test]
    public function getAuditLogByIdReturnsLog(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(true);

        $auditLog = $this->createMock(AuditLog::class);
        $auditLog->method('toArray')->willReturn([
            'id' => 'test-id',
            'action' => 'test_action'
        ]);

        $this->auditLogRepository->method('findOneBy')
            ->with(['id' => 'test-id', 'unit' => $this->unit])
            ->willReturn($auditLog);

        $result = $this->service->getAuditLogById($this->user, 'test-id');

        $this->assertEquals('test-id', $result['id']);
    }

    #[Test]
    public function logServerCreatedCreatesCorrectLog(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $serverId = Uuid::v4();
        $hostname = 'test.example.com';

        $result = $this->service->logServerCreated($this->user, $serverId, $hostname);

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function logServerDeletedCreatesCorrectLog(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $serverId = Uuid::v4();
        $hostname = 'test.example.com';

        $result = $this->service->logServerDeleted($this->user, $serverId, $hostname);

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function logUserCreatedCreatesCorrectLog(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $userId = Uuid::v4();
        $email = 'newuser@example.com';

        $result = $this->service->logUserCreated($this->user, $userId, $email);

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function logSshKeyCreatedCreatesCorrectLog(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $keyId = Uuid::v4();
        $keyName = 'test-key';

        $result = $this->service->logSshKeyCreated($this->user, $keyId, $keyName);

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function logAccessGrantedCreatesCorrectLog(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $serverId = Uuid::v4();
        $serverName = 'test.example.com';
        $targetUsername = 'targetuser';

        $result = $this->service->logAccessGranted($this->user, $serverId, $serverName, $targetUsername);

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function logLoginAttemptCreatesCorrectLog(): void
    {
        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $email = 'user@example.com';
        $ipAddress = '192.168.1.1';

        $result = $this->service->logLoginAttempt($this->unit, $this->user, $email, true, $ipAddress);

        $this->assertInstanceOf(AuditLog::class, $result);
    }

    #[Test]
    public function cleanupOldLogsDeletesOldEntries(): void
    {
        $query = $this->createMock(Query::class);
        $query->method('execute')->willReturn(10);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('delete')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);

        $this->entityManager->method('createQueryBuilder')->willReturn($queryBuilder);

        $deletedCount = $this->service->cleanupOldLogs(30);

        $this->assertEquals(10, $deletedCount);
    }

    #[Test]
    public function getAvailableActionsWithoutPermissionThrowsException(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to view audit logs');

        $this->service->getAvailableActions($this->user);
    }

    #[Test]
    public function getAvailableActionsReturnsActions(): void
    {
        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(true);

        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn([
            ['action' => 'server_created'],
            ['action' => 'user_created']
        ]);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('join')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('setParameter')->willReturnSelf();
        $queryBuilder->method('getQuery')->willReturn($query);

        $this->entityManager->method('createQueryBuilder')->willReturn($queryBuilder);

        $result = $this->service->getAvailableActions($this->user);

        $this->assertEquals(['server_created', 'user_created'], $result);
    }
}