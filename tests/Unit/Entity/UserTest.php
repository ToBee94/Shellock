<?php

namespace Shellock\Tests\Unit\Entity;

use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Entity\SshKey;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(User::class)]
class UserTest extends TestCase
{
    private User $user;
    private Unit $unit;

    protected function setUp(): void
    {
        $this->unit = new Unit();
        $this->unit->setName('Test Unit');

        $this->user = new User();
        $this->user->setEmail('test@example.com');
        $this->user->setUsername('testuser');
        $this->user->setPassword('hashed_password');
        $this->user->setUnit($this->unit);
    }

    public function testUserCreation(): void
    {
        $this->assertNotNull($this->user->getId());
        $this->assertEquals('test@example.com', $this->user->getEmail());
        $this->assertEquals('testuser', $this->user->getUsername());
        $this->assertEquals('hashed_password', $this->user->getPassword());
        $this->assertTrue($this->user->isActive());
        $this->assertInstanceOf(\DateTimeInterface::class, $this->user->getCreatedAt());
    }

    public function testUserIdentifier(): void
    {
        $this->assertEquals('test@example.com', $this->user->getUserIdentifier());
    }

    public function testDefaultRoles(): void
    {
        $roles = $this->user->getRoles();
        $this->assertContains('ROLE_USER', $roles);
        $this->assertCount(1, $roles);
    }

    public function testCustomRoles(): void
    {
        $this->user->setRoles(['ROLE_ADMIN', 'ROLE_MANAGER']);
        $roles = $this->user->getRoles();

        $this->assertContains('ROLE_USER', $roles);
        $this->assertContains('ROLE_ADMIN', $roles);
        $this->assertContains('ROLE_MANAGER', $roles);
        $this->assertCount(3, $roles);
    }

    public function testPermissions(): void
    {
        $permissions = ['manage_users', 'manage_servers'];
        $this->user->setPermissions($permissions);

        $this->assertEquals($permissions, $this->user->getPermissions());
        $this->assertTrue($this->user->hasPermission('manage_users'));
        $this->assertTrue($this->user->hasPermission('manage_servers'));
        $this->assertFalse($this->user->hasPermission('manage_keys'));
    }

    public function testSshKeyRelation(): void
    {
        $sshKey = new SshKey();
        $sshKey->setName('Test Key');
        $sshKey->setPublicKey('ssh-rsa AAAAB3NzaC1yc2E test@example.com');
        $sshKey->setUser($this->user);

        $this->user->addSshKey($sshKey);

        $this->assertCount(1, $this->user->getSshKeys());
        $this->assertSame($sshKey, $this->user->getSshKeys()->first());
        $this->assertSame($this->user, $sshKey->getUser());
    }

    public function testRemoveSshKey(): void
    {
        $sshKey = new SshKey();
        $sshKey->setName('Test Key');
        $sshKey->setPublicKey('ssh-rsa AAAAB3NzaC1yc2E test@example.com');
        $sshKey->setUser($this->user);

        $this->user->addSshKey($sshKey);
        $this->assertCount(1, $this->user->getSshKeys());

        $this->user->removeSshKey($sshKey);
        $this->assertCount(0, $this->user->getSshKeys());
    }

    public function testUnitRelation(): void
    {
        $this->assertSame($this->unit, $this->user->getUnit());

        $newUnit = new Unit();
        $newUnit->setName('New Unit');

        $this->user->setUnit($newUnit);
        $this->assertSame($newUnit, $this->user->getUnit());
    }

    public function testEraseCredentials(): void
    {
        $this->user->eraseCredentials();
        // This method should not throw any exceptions
        $this->assertTrue(true);
    }
}