<?php

namespace Shellock\Tests\Unit\Entity;

use Shellock\Entity\SshKey;
use Shellock\Entity\User;
use Shellock\Entity\Unit;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SshKey::class)]
class SshKeyTest extends TestCase
{
    private SshKey $sshKey;
    private User $user;

    protected function setUp(): void
    {
        $unit = new Unit();
        $unit->setName('Test Unit');

        $this->user = new User();
        $this->user->setEmail('test@example.com');
        $this->user->setUsername('testuser');
        $this->user->setUnit($unit);

        $this->sshKey = new SshKey();
    }

    public function testSshKeyCreation(): void
    {
        $this->sshKey->setName('Test Key');
        $this->sshKey->setPublicKey('ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7 test@example.com');
        $this->sshKey->setUser($this->user);

        $this->assertNotNull($this->sshKey->getId());
        $this->assertEquals('Test Key', $this->sshKey->getName());
        $this->assertEquals('ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7 test@example.com', $this->sshKey->getPublicKey());
        $this->assertEquals('ssh-rsa', $this->sshKey->getKeyType());
        $this->assertTrue($this->sshKey->isActive());
        $this->assertInstanceOf(\DateTimeInterface::class, $this->sshKey->getCreatedAt());
        $this->assertSame($this->user, $this->sshKey->getUser());
    }

    public function testKeyTypeExtraction(): void
    {
        $testCases = [
            'ssh-rsa AAAAB3NzaC1yc2E test@example.com' => 'ssh-rsa',
            'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5 test@example.com' => 'ssh-ed25519',
            'ecdsa-sha2-nistp256 AAAAE2VjZHNhLXNoYTI test@example.com' => 'ecdsa-sha2-nistp256',
        ];

        foreach ($testCases as $publicKey => $expectedType) {
            $this->sshKey->setPublicKey($publicKey);
            $this->assertEquals($expectedType, $this->sshKey->getKeyType());
        }
    }

    public function testComment(): void
    {
        $comment = 'This is a test SSH key';
        $this->sshKey->setComment($comment);

        $this->assertEquals($comment, $this->sshKey->getComment());
    }

    public function testActivation(): void
    {
        $this->assertTrue($this->sshKey->isActive());

        $this->sshKey->setIsActive(false);
        $this->assertFalse($this->sshKey->isActive());

        $this->sshKey->setIsActive(true);
        $this->assertTrue($this->sshKey->isActive());
    }

    public function testLastUsed(): void
    {
        $this->assertNull($this->sshKey->getLastUsed());

        $now = new \DateTime();
        $this->sshKey->setLastUsed($now);

        $this->assertSame($now, $this->sshKey->getLastUsed());
    }

    public function testFingerprint(): void
    {
        $publicKey = 'ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7vqtA test@example.com';
        $this->sshKey->setPublicKey($publicKey);

        $fingerprint = $this->sshKey->getFingerprint();

        $this->assertIsString($fingerprint);
        $this->assertEquals(32, strlen($fingerprint)); // MD5 hash length
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $fingerprint);
    }

    public function testUserRelation(): void
    {
        $this->sshKey->setUser($this->user);

        $this->assertSame($this->user, $this->sshKey->getUser());

        // Test bidirectional relationship
        $this->user->addSshKey($this->sshKey);
        $this->assertContains($this->sshKey, $this->user->getSshKeys());
    }

    public function testKeyValidation(): void
    {
        // Valid key formats should not throw exceptions
        $validKeys = [
            'ssh-rsa AAAAB3NzaC1yc2E test@example.com',
            'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5 test@example.com',
            'ecdsa-sha2-nistp256 AAAAE2VjZHNhLXNoYTI test@example.com',
        ];

        foreach ($validKeys as $key) {
            $this->sshKey->setPublicKey($key);
            $this->assertEquals($key, $this->sshKey->getPublicKey());
        }
    }
}