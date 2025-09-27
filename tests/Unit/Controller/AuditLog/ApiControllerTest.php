<?php

namespace Shellock\Tests\Unit\Controller\AuditLog;

use Shellock\Controller\AuditLog\ApiController;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Service\AuditLogService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Uuid;

#[CoversClass(ApiController::class)]
class ApiControllerTest extends TestCase
{
    private ApiController $controller;
    private AuditLogService|MockObject $auditLogService;
    private User|MockObject $user;
    private Unit|MockObject $unit;

    protected function setUp(): void
    {
        $this->auditLogService = $this->createMock(AuditLogService::class);
        $this->controller = new ApiController($this->auditLogService);

        $this->unit = $this->createMock(Unit::class);
        $this->user = $this->createMock(User::class);
        $this->user->method('getUnit')->willReturn($this->unit);

        // Mock the getUser method
        $controller = $this->getMockBuilder(ApiController::class)
            ->setConstructorArgs([$this->auditLogService])
            ->onlyMethods(['getUser'])
            ->getMock();
        $controller->method('getUser')->willReturn($this->user);
        $this->controller = $controller;
    }

    #[Test]
    public function listReturnsAuditLogsSuccessfully(): void
    {
        $request = new Request([
            'limit' => '50',
            'offset' => '0',
            'action' => 'server_created'
        ]);

        $mockAuditLogs = [
            [
                'id' => 'test-id-1',
                'action' => 'server_created',
                'timestamp' => '2023-01-01 12:00:00'
            ]
        ];

        $this->auditLogService->method('getAuditLogs')
            ->with(
                $this->user,
                50,
                0,
                'server_created',
                null,
                null,
                null,
                null,
                null
            )
            ->willReturn($mockAuditLogs);

        $this->auditLogService->method('getAuditLogCount')
            ->with($this->user, 'server_created', null, null, null, null, null)
            ->willReturn(1);

        $response = $this->controller->list($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('auditLogs', $data);
        $this->assertArrayHasKey('pagination', $data);
        $this->assertEquals($mockAuditLogs, $data['auditLogs']);
        $this->assertEquals(1, $data['pagination']['total']);
    }

    #[Test]
    public function listHandlesAccessDeniedException(): void
    {
        $request = new Request();

        $this->auditLogService->method('getAuditLogs')
            ->willThrowException(new AccessDeniedException('Insufficient permissions'));

        $response = $this->controller->list($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(403, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertEquals('Insufficient permissions', $data['error']);
    }

    #[Test]
    public function listHandlesGenericException(): void
    {
        $request = new Request();

        $this->auditLogService->method('getAuditLogs')
            ->willThrowException(new \Exception('Database error'));

        $response = $this->controller->list($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(403, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertEquals('Database error', $data['error']);
    }

    #[Test]
    public function exportReturnsAuditLogsForExport(): void
    {
        $request = new Request(['action' => 'user_created']);

        $mockAuditLogs = [
            [
                'id' => 'test-id-1',
                'action' => 'user_created',
                'timestamp' => '2023-01-01 12:00:00'
            ]
        ];

        $this->user->method('hasPermission')->with('export_audit_logs')->willReturn(true);
        $this->user->method('getUsername')->willReturn('testuser');

        $this->auditLogService->method('getAuditLogs')
            ->with(
                $this->user,
                10000,
                0,
                'user_created',
                null,
                null,
                $this->anything(),
                $this->anything(),
                null
            )
            ->willReturn($mockAuditLogs);

        $response = $this->controller->export($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('auditLogs', $data);
        $this->assertEquals($mockAuditLogs, $data['auditLogs']);
    }

    #[Test]
    public function exportHandlesAccessDeniedException(): void
    {
        $request = new Request();

        $this->user->method('hasPermission')->with('export_audit_logs')->willReturn(false);

        $response = $this->controller->export($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(403, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertEquals('Insufficient permissions to export audit logs', $data['error']);
    }

    #[Test]
    public function getStatisticsReturnsStatisticsSuccessfully(): void
    {
        $request = new Request();

        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(true);

        // Mock the service calls that getStatistics makes
        $this->auditLogService->method('getAuditLogCount')
            ->willReturnOnConsecutiveCalls(5, 10, 15, 2, 3, 25, 30, 42);

        $this->auditLogService->method('getAvailableResourceTypes')
            ->with($this->user)
            ->willReturn(['server', 'user']);

        $response = $this->controller->getStatistics($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('statistics', $data);
        $this->assertArrayHasKey('total', $data['statistics']);
        $this->assertArrayHasKey('bySeverity', $data['statistics']);
        $this->assertArrayHasKey('byResourceType', $data['statistics']);
    }

    #[Test]
    public function getStatisticsHandlesAccessDeniedException(): void
    {
        $request = new Request();

        $this->user->method('hasPermission')->with('view_audit_logs')->willReturn(false);

        $response = $this->controller->getStatistics($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(403, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertEquals('Insufficient permissions to view audit logs', $data['error']);
    }

    #[Test]
    public function showReturnsAuditLogById(): void
    {
        $auditLogId = (string) Uuid::v4();

        $mockAuditLog = [
            'id' => $auditLogId,
            'action' => 'server_created',
            'timestamp' => '2023-01-01 12:00:00'
        ];

        $this->auditLogService->method('getAuditLogById')
            ->with($this->user, $auditLogId)
            ->willReturn($mockAuditLog);

        $response = $this->controller->show($auditLogId);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(200, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('auditLog', $data);
        $this->assertEquals($mockAuditLog, $data['auditLog']);
    }

    #[Test]
    public function showHandlesInvalidArgumentException(): void
    {
        $auditLogId = 'invalid-id';

        $this->auditLogService->method('getAuditLogById')
            ->willThrowException(new \InvalidArgumentException('Audit log not found'));

        $response = $this->controller->show($auditLogId);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(404, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertEquals('Audit log not found', $data['error']);
    }

    #[Test]
    public function showHandlesAccessDeniedException(): void
    {
        $auditLogId = (string) Uuid::v4();

        $this->auditLogService->method('getAuditLogById')
            ->willThrowException(new AccessDeniedException('Insufficient permissions'));

        $response = $this->controller->show($auditLogId);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertEquals(403, $response->getStatusCode());

        $data = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('error', $data);
        $this->assertEquals('Insufficient permissions', $data['error']);
    }
}