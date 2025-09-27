<?php

namespace Shellock\Tests\Unit\Service;

use Shellock\Entity\SshKey;
use Shellock\Entity\User;
use Shellock\Service\SshKeyManagementService;
use Shellock\Service\SshKeyService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(SshKeyManagementService::class)]
class SshKeyManagementServiceTest extends TestCase
{
    private SshKeyManagementService $service;
    private EntityManagerInterface|MockObject $entityManager;
    private SshKeyService|MockObject $sshKeyService;
    private EntityRepository|MockObject $sshKeyRepository;
    private User|MockObject $user;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->sshKeyService = $this->createMock(SshKeyService::class);
        $this->sshKeyRepository = $this->createMock(EntityRepository::class);

        $this->entityManager->method('getRepository')
            ->with(SshKey::class)
            ->willReturn($this->sshKeyRepository);

        $this->service = new SshKeyManagementService(
            $this->entityManager,
            $this->sshKeyService
        );

        $this->user = $this->createMock(User::class);
    }

    #[Test]
    public function delegatesGetUserSshKeysToSshKeyService(): void
    {
        $expectedKeys = [
            ['id' => '1', 'name' => 'key1', 'type' => 'ssh-rsa'],
            ['id' => '2', 'name' => 'key2', 'type' => 'ssh-ed25519']
        ];

        $this->sshKeyService->expects($this->once())
            ->method('getUserSshKeys')
            ->with($this->user)
            ->willReturn($expectedKeys);

        $result = $this->service->getUserSshKeys($this->user);

        $this->assertEquals($expectedKeys, $result);
    }

    #[Test]
    public function delegatesAddSshKeyToSshKeyService(): void
    {
        $expectedResult = $this->createMock(\Shellock\DTO\SshKeyResponse::class);

        $this->sshKeyService->expects($this->once())
            ->method('addSshKey')
            ->with($this->user, 'test-key', 'ssh-rsa AAAAB3...', 'comment')
            ->willReturn($expectedResult);

        $result = $this->service->addSshKey($this->user, 'test-key', 'ssh-rsa AAAAB3...', 'comment');

        $this->assertEquals($expectedResult, $result);
    }

    #[Test]
    public function delegatesDeleteSshKeyToSshKeyService(): void
    {
        $this->sshKeyService->expects($this->once())
            ->method('deleteSshKey')
            ->with($this->user, 'key-id');

        $this->service->deleteSshKey($this->user, 'key-id');
    }

    #[Test]
    public function delegatesToggleSshKeyToSshKeyService(): void
    {
        $expectedResult = $this->createMock(\Shellock\DTO\SshKeyResponse::class);

        $this->sshKeyService->expects($this->once())
            ->method('toggleSshKey')
            ->with($this->user, 'key-id')
            ->willReturn($expectedResult);

        $result = $this->service->toggleSshKey($this->user, 'key-id');

        $this->assertEquals($expectedResult, $result);
    }

    #[Test]
    public function delegatesGetKeysForServerUserToSshKeyService(): void
    {
        $expectedKeys = ['ssh-rsa AAAAB3...', 'ssh-ed25519 AAAAC3...'];

        $this->sshKeyService->expects($this->once())
            ->method('getKeysForServerUser')
            ->with('server-id', 'username')
            ->willReturn($expectedKeys);

        $result = $this->service->getKeysForServerUser('server-id', 'username');

        $this->assertEquals($expectedKeys, $result);
    }

    #[Test]
    public function calculatesKeyStatisticsCorrectly(): void
    {
        $sshKey1 = $this->createMock(SshKey::class);
        $sshKey1->method('isActive')->willReturn(true);
        $sshKey1->method('getPublicKey')->willReturn('ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABAQ...');

        $sshKey2 = $this->createMock(SshKey::class);
        $sshKey2->method('isActive')->willReturn(false);
        $sshKey2->method('getPublicKey')->willReturn('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI...');

        $sshKey3 = $this->createMock(SshKey::class);
        $sshKey3->method('isActive')->willReturn(true);
        $sshKey3->method('getPublicKey')->willReturn('ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABAQ...');

        $keys = [$sshKey1, $sshKey2, $sshKey3];

        $this->sshKeyRepository->method('findBy')
            ->with(['user' => $this->user])
            ->willReturn($keys);

        $result = $this->service->getKeyStatistics($this->user);

        $expected = [
            'total' => 3,
            'active' => 2,
            'inactive' => 1,
            'types' => [
                'ssh-rsa' => 2,
                'ssh-ed25519' => 1
            ]
        ];

        $this->assertEquals($expected, $result);
    }

    #[Test]
    public function handlesEmptyKeyListInStatistics(): void
    {
        $this->sshKeyRepository->method('findBy')
            ->with(['user' => $this->user])
            ->willReturn([]);

        $result = $this->service->getKeyStatistics($this->user);

        $expected = [
            'total' => 0,
            'active' => 0,
            'inactive' => 0,
            'types' => []
        ];

        $this->assertEquals($expected, $result);
    }

    #[Test]
    #[DataProvider('keyTypeProvider')]
    public function extractsKeyTypeCorrectly(string $publicKey, string $expectedType): void
    {
        $sshKey = $this->createMock(SshKey::class);
        $sshKey->method('isActive')->willReturn(true);
        $sshKey->method('getPublicKey')->willReturn($publicKey);

        $this->sshKeyRepository->method('findBy')
            ->with(['user' => $this->user])
            ->willReturn([$sshKey]);

        $result = $this->service->getKeyStatistics($this->user);

        $this->assertEquals([$expectedType => 1], $result['types']);
    }

    public static function keyTypeProvider(): array
    {
        return [
            'RSA key' => ['ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABAQ...', 'ssh-rsa'],
            'Ed25519 key' => ['ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAI...', 'ssh-ed25519'],
            'ECDSA key' => ['ecdsa-sha2-nistp256 AAAAE2VjZHNhLXNoYTI...', 'ecdsa-sha2-nistp256'],
            'DSA key' => ['ssh-dss AAAAB3NzaC1kc3MAAACBAP...', 'ssh-dss'],
            'Empty key' => ['', ''],
            'Invalid key' => ['invalid-key-format', 'invalid-key-format'],
            'Key without space' => ['ssh-rsa-without-space', 'ssh-rsa-without-space'],
        ];
    }

    #[Test]
    public function handlesKeyWithoutSpacesInExtraction(): void
    {
        $sshKey = $this->createMock(SshKey::class);
        $sshKey->method('isActive')->willReturn(true);
        $sshKey->method('getPublicKey')->willReturn('malformed-key');

        $this->sshKeyRepository->method('findBy')
            ->with(['user' => $this->user])
            ->willReturn([$sshKey]);

        $result = $this->service->getKeyStatistics($this->user);

        $this->assertEquals(['malformed-key' => 1], $result['types']);
    }
}