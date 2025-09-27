<?php

namespace Shellock\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Service\AuditLogService;
use Shellock\Service\UserManagementService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversClass(UserManagementService::class)]
class UserManagementServiceTest extends TestCase
{
    private UserManagementService $service;
    private EntityManagerInterface|MockObject $entityManager;
    private UserPasswordHasherInterface|MockObject $passwordHasher;
    private AuditLogService|MockObject $auditLogService;
    private EntityRepository|MockObject $userRepository;
    private User|MockObject $currentUser;
    private Unit|MockObject $unit;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->passwordHasher = $this->createMock(UserPasswordHasherInterface::class);
        $this->auditLogService = $this->createMock(AuditLogService::class);
        $this->userRepository = $this->createMock(EntityRepository::class);

        $this->entityManager->method('getRepository')
            ->with(User::class)
            ->willReturn($this->userRepository);

        $this->service = new UserManagementService(
            $this->entityManager,
            $this->passwordHasher,
            $this->auditLogService
        );

        $this->unit = $this->createMock(Unit::class);
        $this->currentUser = $this->createMock(User::class);
        $this->currentUser->method('getUnit')->willReturn($this->unit);
    }

    public function testGetUsersForUnitWithoutPermission(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage users');

        $this->service->getUsersForUnit($this->currentUser);
    }

    public function testGetUsersForUnitSuccess(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(true);

        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn($this->createMock(\Symfony\Component\Uid\Uuid::class));
        $user->method('getUsername')->willReturn('testuser');
        $user->method('getEmail')->willReturn('test@example.com');
        $user->method('getPermissions')->willReturn(['manage_users']);
        $user->method('getCreatedAt')->willReturn(new \DateTime());

        $this->userRepository->method('findBy')
            ->with(['unit' => $this->unit])
            ->willReturn([$user]);

        $result = $this->service->getUsersForUnit($this->currentUser);

        $this->assertIsArray($result);
        $this->assertCount(1, $result);
        $this->assertEquals('testuser', $result[0]['username']);
        $this->assertEquals('test@example.com', $result[0]['email']);
    }

    public function testCreateUserWithoutPermission(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage users');

        $this->service->createUser($this->currentUser, 'test@example.com', 'password', 'testuser');
    }

    public function testCreateUserSuccess(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(true);

        $this->passwordHasher->method('hashPassword')
            ->willReturn('hashed_password');

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->createUser(
            $this->currentUser,
            'test@example.com',
            'password',
            'testuser',
            ['manage_users']
        );

        $this->assertInstanceOf(User::class, $result);
    }

    public function testUpdateUserWithoutPermission(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage users');

        $this->service->updateUser($this->currentUser, 'user-id', []);
    }

    public function testUpdateUserNotFound(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(true);

        $this->userRepository->method('findOneBy')
            ->with(['id' => 'user-id', 'unit' => $this->unit])
            ->willReturn(null);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('User not found');

        $this->service->updateUser($this->currentUser, 'user-id', []);
    }

    public function testUpdateUserSuccess(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(true);

        $user = $this->createMock(User::class);
        $user->expects($this->once())->method('setUsername')->with('newusername');
        $user->expects($this->once())->method('setEmail')->with('new@example.com');

        $this->userRepository->method('findOneBy')
            ->with(['id' => 'user-id', 'unit' => $this->unit])
            ->willReturn($user);

        $this->entityManager->expects($this->once())->method('flush');

        $this->service->updateUser($this->currentUser, 'user-id', [
            'username' => 'newusername',
            'email' => 'new@example.com'
        ]);
    }

    public function testDeleteUserWithoutPermission(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(false);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to manage users');

        $this->service->deleteUser($this->currentUser, 'user-id');
    }

    public function testDeleteUserSelf(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(true);

        $userId = $this->createMock(\Symfony\Component\Uid\Uuid::class);
        $userId->method('equals')->willReturn(true);

        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn($userId);

        $this->userRepository->method('findOneBy')
            ->with(['id' => 'user-id', 'unit' => $this->unit])
            ->willReturn($user);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Cannot delete your own account');

        $this->service->deleteUser($this->currentUser, 'user-id');
    }

    public function testDeleteUserSuccess(): void
    {
        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(true);

        $userId = $this->createMock(\Symfony\Component\Uid\Uuid::class);
        $userId->method('equals')->willReturn(false);

        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn($userId);

        $this->userRepository->method('findOneBy')
            ->with(['id' => 'user-id', 'unit' => $this->unit])
            ->willReturn($user);

        $this->entityManager->expects($this->once())->method('remove')->with($user);
        $this->entityManager->expects($this->once())->method('flush');

        $this->service->deleteUser($this->currentUser, 'user-id');
    }

    public function testChangePasswordInvalidCurrent(): void
    {
        $this->passwordHasher->method('isPasswordValid')
            ->with($this->currentUser, 'wrong_password')
            ->willReturn(false);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Current password is incorrect');

        $this->service->changePassword($this->currentUser, 'wrong_password', 'new_password');
    }

    public function testChangePasswordTooShort(): void
    {
        $this->passwordHasher->method('isPasswordValid')
            ->with($this->currentUser, 'current_password')
            ->willReturn(true);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('New password must be at least 8 characters long');

        $this->service->changePassword($this->currentUser, 'current_password', 'short');
    }

    public function testChangePasswordSuccess(): void
    {
        $this->passwordHasher->method('isPasswordValid')
            ->with($this->currentUser, 'current_password')
            ->willReturn(true);

        $this->passwordHasher->method('hashPassword')
            ->with($this->currentUser, 'new_password123')
            ->willReturn('hashed_new_password');

        $this->currentUser->expects($this->once())
            ->method('setPassword')
            ->with('hashed_new_password');

        $this->entityManager->expects($this->once())->method('flush');

        $this->service->changePassword($this->currentUser, 'current_password', 'new_password123');
    }

    public function testGetUserDetailsWithoutPermission(): void
    {
        $userId = $this->createMock(\Symfony\Component\Uid\Uuid::class);
        $userId->method('equals')->willReturn(false);

        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn($userId);

        $this->currentUser->method('hasPermission')->with('manage_users')->willReturn(false);

        $this->userRepository->method('findOneBy')
            ->with(['id' => 'user-id', 'unit' => $this->unit])
            ->willReturn($user);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Insufficient permissions to view user details');

        $this->service->getUserDetails($this->currentUser, 'user-id');
    }

    public function testGetUserDetailsSuccess(): void
    {
        // Use a real UUID for the test instead of mocking
        $userId = \Symfony\Component\Uid\Uuid::v4();

        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn($userId);
        $user->method('getUsername')->willReturn('testuser');
        $user->method('getEmail')->willReturn('test@example.com');
        $user->method('getPermissions')->willReturn(['manage_users']);
        $user->method('getCreatedAt')->willReturn(new \DateTime());
        $user->method('getUnit')->willReturn($this->unit);

        $unitId = \Symfony\Component\Uid\Uuid::v4();
        $this->unit->method('getId')->willReturn($unitId);
        $this->unit->method('getName')->willReturn('Test Unit');

        // Make the current user the same as the user being viewed (self-view)
        $this->currentUser->method('getId')->willReturn($userId);

        $this->userRepository->method('findOneBy')
            ->with(['id' => $userId->toString(), 'unit' => $this->unit])
            ->willReturn($user);

        $result = $this->service->getUserDetails($this->currentUser, $userId->toString());

        $this->assertIsArray($result);
        $this->assertEquals($userId->toString(), $result['id']);
        $this->assertEquals('testuser', $result['username']);
        $this->assertEquals('test@example.com', $result['email']);
    }
}
