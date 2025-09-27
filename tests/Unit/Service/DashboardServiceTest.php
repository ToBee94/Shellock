<?php

namespace Shellock\Tests\Unit\Service;

use Shellock\Entity\Server;
use Shellock\Entity\SshKey;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Service\DashboardService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(DashboardService::class)]

class DashboardServiceTest extends TestCase
{
    private DashboardService $service;
    private EntityManagerInterface|MockObject $entityManager;
    private EntityRepository|MockObject $userRepository;
    private EntityRepository|MockObject $serverRepository;
    private EntityRepository|MockObject $sshKeyRepository;
    private User|MockObject $user;
    private Unit|MockObject $unit;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->userRepository = $this->createMock(EntityRepository::class);
        $this->serverRepository = $this->createMock(EntityRepository::class);
        $this->sshKeyRepository = $this->createMock(EntityRepository::class);

        $this->entityManager->method('getRepository')
            ->willReturnCallback(function ($className) {
                return match ($className) {
                    User::class => $this->userRepository,
                    Server::class => $this->serverRepository,
                    SshKey::class => $this->sshKeyRepository,
                    default => null,
                };
            });

        $this->service = new DashboardService($this->entityManager);

        $this->unit = $this->createMock(Unit::class);
        $this->user = $this->createMock(User::class);
        $this->user->method('getUnit')->willReturn($this->unit);
    }

    #[Test]
    public function getStatistics(): void
    {
        // Mock unit users
        $unitUser1 = $this->createMock(User::class);
        $unitUser2 = $this->createMock(User::class);
        $unitUsers = [$unitUser1, $unitUser2];

        $this->userRepository->method('findBy')
            ->with(['unit' => $this->unit])
            ->willReturn($unitUsers);

        $this->userRepository->method('count')
            ->with(['unit' => $this->unit])
            ->willReturn(2);

        $this->serverRepository->method('count')
            ->with(['unit' => $this->unit])
            ->willReturn(3);

        // Mock SSH key counts for each user
        $this->sshKeyRepository->method('count')
            ->willReturnCallback(function ($criteria) use ($unitUser1, $unitUser2) {
                if ($criteria['user'] === $unitUser1) {
                    return 2;
                } elseif ($criteria['user'] === $unitUser2) {
                    return 3;
                }
                return 0;
            });

        $result = $this->service->getStatistics($this->user);

        $expected = [
            'total_users' => 2,
            'total_ssh_keys' => 5, // 2 + 3
            'total_servers' => 3,
            'active_sessions' => 1,
        ];

        $this->assertEquals($expected, $result);
    }

    #[Test]
    public function getStatisticsWithNoSshKeys(): void
    {
        $this->userRepository->method('findBy')
            ->with(['unit' => $this->unit])
            ->willReturn([]);

        $this->userRepository->method('count')
            ->with(['unit' => $this->unit])
            ->willReturn(0);

        $this->serverRepository->method('count')
            ->with(['unit' => $this->unit])
            ->willReturn(0);

        $result = $this->service->getStatistics($this->user);

        $expected = [
            'total_users' => 0,
            'total_ssh_keys' => 0,
            'total_servers' => 0,
            'active_sessions' => 1,
        ];

        $this->assertEquals($expected, $result);
    }

    #[Test]
    public function getStatisticsWithLargeNumbers(): void
    {
        // Create multiple users for testing
        $unitUsers = [];
        for ($i = 0; $i < 10; $i++) {
            $unitUsers[] = $this->createMock(User::class);
        }

        $this->userRepository->method('findBy')
            ->with(['unit' => $this->unit])
            ->willReturn($unitUsers);

        $this->userRepository->method('count')
            ->with(['unit' => $this->unit])
            ->willReturn(10);

        $this->serverRepository->method('count')
            ->with(['unit' => $this->unit])
            ->willReturn(50);

        // Each user has 5 SSH keys
        $this->sshKeyRepository->method('count')
            ->willReturn(5);

        $result = $this->service->getStatistics($this->user);

        $expected = [
            'total_users' => 10,
            'total_ssh_keys' => 50, // 10 users * 5 keys each
            'total_servers' => 50,
            'active_sessions' => 1,
        ];

        $this->assertEquals($expected, $result);
    }
}