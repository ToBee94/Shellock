<?php

namespace Shellock\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use Shellock\Entity\Server;
use Symfony\Component\Uid\Uuid;
use Shellock\Entity\ServerUser;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Service\AuditLogService;
use Shellock\Service\ServerManagementService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(ServerManagementService::class)]
class ServerManagementServiceTest extends TestCase
{
    private ServerManagementService $service;
    private EntityManagerInterface|MockObject $entityManager;
    private AuditLogService|MockObject $auditLogService;
    private EntityRepository|MockObject $serverRepository;
    private EntityRepository|MockObject $serverUserRepository;
    private EntityRepository|MockObject $userRepository;
    private User|MockObject $user;
    private Unit|MockObject $unit;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->auditLogService = $this->createMock(AuditLogService::class);
        $this->serverRepository = $this->createMock(EntityRepository::class);
        $this->serverUserRepository = $this->createMock(EntityRepository::class);
        $this->userRepository = $this->createMock(EntityRepository::class);

        $this->entityManager->method('getRepository')
            ->willReturnCallback(function ($className) {
                return match ($className) {
                    Server::class => $this->serverRepository,
                    ServerUser::class => $this->serverUserRepository,
                    User::class => $this->userRepository,
                    default => null,
                };
            });

        $this->service = new ServerManagementService($this->entityManager, $this->auditLogService);

        $this->unit = $this->createMock(Unit::class);
        $this->user = $this->createMock(User::class);
        $this->user->method('getUnit')->willReturn($this->unit);
    }

    public function testCreateServerWithoutPermission(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage servers');

        $this->service->createServer($this->user, 'test-server');
    }

    public function testCreateServerWithExistingHostname(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $existingServer = $this->createMock(Server::class);
        $this->serverRepository->method('findOneBy')
            ->with(['hostname' => 'test-server', 'unit' => $this->unit])
            ->willReturn($existingServer);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Server with this hostname already exists');

        $this->service->createServer($this->user, 'test-server');
    }

    public function testCreateServerSuccess(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $this->serverRepository->method('findOneBy')
            ->with(['hostname' => 'test-server', 'unit' => $this->unit])
            ->willReturn(null);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->createServer($this->user, 'test-server', 'Test description');

        $this->assertInstanceOf(Server::class, $result);
    }

    public function testGetServersForUserWithoutPermission(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to view servers');

        $this->service->getServersForUser($this->user);
    }

    public function testGetServersForUserSuccess(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $server = $this->createMock(Server::class);
        $server->method('getId')->willReturn($this->createMock(\Symfony\Component\Uid\Uuid::class));
        $server->method('getHostname')->willReturn('test-server');
        $server->method('getDescription')->willReturn('Test description');
        $server->method('isRegistered')->willReturn(true);
        $server->method('getRegistrationCode')->willReturn('test-code');
        $server->method('getCreatedAt')->willReturn(new \DateTime());
        $server->method('getLastSeen')->willReturn(new \DateTime());
        $server->method('getServerUsers')->willReturn(new \Doctrine\Common\Collections\ArrayCollection());
        $server->method('getServerGroups')->willReturn(new \Doctrine\Common\Collections\ArrayCollection());

        $this->serverRepository->method('findBy')
            ->with(['unit' => $this->unit])
            ->willReturn([$server]);

        $result = $this->service->getServersForUser($this->user);

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertEquals('test-server', $result[0]['hostname']);
    }

    public function testAddServerUserWithoutPermission(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage servers');

        $this->service->addServerUser($this->user, 'server-id', 'username');
    }

    public function testAddServerUserWithNonExistentServer(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $this->serverRepository->method('findOneBy')
            ->with(['id' => 'server-id', 'unit' => $this->unit])
            ->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Server not found');

        $this->service->addServerUser($this->user, 'server-id', 'username');
    }

    public function testAddServerUserWithExistingUsername(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $server = $this->createMock(Server::class);
        $existingServerUser = $this->createMock(ServerUser::class);
        $existingServerUser->method('getUsername')->willReturn('username');

        $server->method('getServerUsers')
            ->willReturn(new \Doctrine\Common\Collections\ArrayCollection([$existingServerUser]));

        $this->serverRepository->method('findOneBy')
            ->with(['id' => 'server-id', 'unit' => $this->unit])
            ->willReturn($server);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Server user already exists');

        $this->service->addServerUser($this->user, 'server-id', 'username');
    }

    public function testAddServerUserSuccess(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $serverId = Uuid::v4();
        $server = $this->createMock(Server::class);
        $server->method('getId')->willReturn($serverId);
        $server->method('getHostname')->willReturn('test-server');
        $server->method('getServerUsers')
            ->willReturn(new \Doctrine\Common\Collections\ArrayCollection());

        $this->serverRepository->method('findOneBy')
            ->with(['id' => 'server-id', 'unit' => $this->unit])
            ->willReturn($server);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->addServerUser($this->user, 'server-id', 'username', 'description');

        $this->assertInstanceOf(ServerUser::class, $result);
    }

    public function testDeleteServerWithoutPermission(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage servers');

        $this->service->deleteServer($this->user, 'server-id');
    }

    public function testDeleteServerUserWithoutPermission(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage servers');

        $this->service->deleteServerUser($this->user, 'server-id', 'server-user-id');
    }

    public function testDeleteServerUserNotFound(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $server = $this->createMock(Server::class);
        $this->serverRepository->method('findOneBy')
            ->with(['id' => 'server-id', 'unit' => $this->unit])
            ->willReturn($server);

        $this->serverUserRepository->method('findOneBy')
            ->with(['id' => 'server-user-id', 'server' => $server])
            ->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Server user not found');

        $this->service->deleteServerUser($this->user, 'server-id', 'server-user-id');
    }

    public function testDeleteServerUserSuccess(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $serverId = Uuid::v4();
        $server = $this->createMock(Server::class);
        $server->method('getId')->willReturn($serverId);
        $server->method('getHostname')->willReturn('test-server');

        $serverUserId = Uuid::v4();
        $serverUser = $this->createMock(ServerUser::class);
        $serverUser->method('getId')->willReturn($serverUserId);
        $serverUser->method('getUsername')->willReturn('test-user');

        $this->serverRepository->method('findOneBy')
            ->with(['id' => 'server-id', 'unit' => $this->unit])
            ->willReturn($server);

        $this->serverUserRepository->method('findOneBy')
            ->with(['id' => 'server-user-id', 'server' => $server])
            ->willReturn($serverUser);

        $this->entityManager->expects($this->once())->method('remove')->with($serverUser);
        $this->entityManager->expects($this->once())->method('flush');

        $this->service->deleteServerUser($this->user, 'server-id', 'server-user-id');
    }

    public function testDeleteServerSuccess(): void
    {
        $this->user->method('hasPermission')->with('manage_servers')->willReturn(true);

        $serverUser = $this->createMock(ServerUser::class);

        $serverId = Uuid::v4();
        $server = $this->createMock(Server::class);
        $server->method('getId')->willReturn($serverId);
        $server->method('getHostname')->willReturn('test-server');
        $server->method('getServerUsers')
            ->willReturn(new \Doctrine\Common\Collections\ArrayCollection([$serverUser]));

        $this->serverRepository->method('findOneBy')
            ->with(['id' => 'server-id', 'unit' => $this->unit])
            ->willReturn($server);

        $this->entityManager->expects($this->exactly(2))->method('remove'); // ServerUser + Server
        $this->entityManager->expects($this->once())->method('flush');

        $this->service->deleteServer($this->user, 'server-id');
    }
}
