<?php

namespace Shellock\Tests\Integration;

use Shellock\Entity\Server;
use Shellock\Entity\ServerUser;
use Shellock\Entity\SshKey;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[\PHPUnit\Framework\Attributes\CoversClass(SshKey::class)]
class SshKeysIntegrationTest extends WebTestCase
{
    private $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        // Clear database
        $this->clearDatabase();
    }

    public function testFullSshKeyWorkflow(): void
    {
        // 1. Create unit, user, and server
        $unit = $this->createUnit();
        $user = $this->createUser($unit);
        $server = $this->createServer($unit);

        // 2. Register server
        $this->registerServer($server);

        // 3. Create server user and grant access
        $serverUser = $this->createServerUser($server, 'testuser');
        $serverUser->addAllowedUser($user);
        $this->entityManager->flush();

        // 4. Add SSH key to user
        $sshKey = $this->createSshKey($user, 'ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7vq test@example.com');

        // Clear entity manager to ensure fresh data
        $this->entityManager->clear();

        // 5. Test SSH key retrieval for server
        $this->client->request('GET', '/api/ssh-keys/' . $server->getId()->toString() . '/testuser');

        $this->assertResponseStatusCodeSame(200);

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('keys', $response);
        $this->assertCount(1, $response['keys']);
        $this->assertEquals($sshKey->getPublicKey(), $response['keys'][0]);

        // 6. Verify last used timestamp was updated
        $sshKeyRepo = $this->entityManager->getRepository(SshKey::class);
        $refreshedSshKey = $sshKeyRepo->find($sshKey->getId());
        $this->assertNotNull($refreshedSshKey->getLastUsed());

        // 7. Verify server last seen was updated
        $serverRepo = $this->entityManager->getRepository(Server::class);
        $refreshedServer = $serverRepo->find($server->getId());
        $this->assertNotNull($refreshedServer->getLastSeen());
    }

    public function testSshKeyRetrievalForUnregisteredServer(): void
    {
        $unit = $this->createUnit();
        $server = $this->createServer($unit);

        // Don't register the server
        $this->client->request('GET', '/api/ssh-keys/' . $server->getId()->toString() . '/testuser');

        $this->assertResponseStatusCodeSame(404);

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('error', $response);
        $this->assertEquals('Server not found or not registered', $response['error']);
    }

    public function testSshKeyRetrievalForNonExistentServerUser(): void
    {
        $unit = $this->createUnit();
        $server = $this->createServer($unit);
        $this->registerServer($server);

        // Request keys for non-existent server user
        $this->client->request('GET', '/api/ssh-keys/' . $server->getId()->toString() . '/nonexistent');

        $this->assertResponseStatusCodeSame(200);

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('keys', $response);
        $this->assertCount(0, $response['keys']);
    }

    public function testSshKeyRetrievalWithInactiveKeys(): void
    {
        $unit = $this->createUnit();
        $user = $this->createUser($unit);
        $server = $this->createServer($unit);

        $this->registerServer($server);

        $serverUser = $this->createServerUser($server, 'testuser');
        $serverUser->addAllowedUser($user);

        $this->entityManager->flush();

        // Create active and inactive SSH keys
        $activeKey = $this->createSshKey($user, 'ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7vq1 active@example.com');
        $inactiveKey = $this->createSshKey($user, 'ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7vq2 inactive@example.com');
        $inactiveKey->setIsActive(false);
        $this->entityManager->persist($inactiveKey);
        $this->entityManager->flush();

        $this->entityManager->clear();

        $this->client->request('GET', '/api/ssh-keys/' . $server->getId()->toString() . '/testuser');

        $this->assertResponseStatusCodeSame(200);

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('keys', $response);
        $this->assertCount(1, $response['keys']); // Only active key should be returned
        $this->assertEquals($activeKey->getPublicKey(), $response['keys'][0]);
    }

    public function testSshKeyRetrievalWithInactiveUser(): void
    {
        $unit = $this->createUnit();
        $user = $this->createUser($unit);
        $user->setIsActive(false); // Deactivate user
        $server = $this->createServer($unit);

        $this->registerServer($server);

        $serverUser = $this->createServerUser($server, 'testuser');
        $serverUser->addAllowedUser($user);

        $this->createSshKey($user, 'ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7vq test@example.com');
        $this->entityManager->flush();

        $this->client->request('GET', '/api/ssh-keys/' . $server->getId()->toString() . '/testuser');

        $this->assertResponseStatusCodeSame(200);

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('keys', $response);
        $this->assertCount(0, $response['keys']); // No keys should be returned for inactive user
    }

    public function testSshKeyDeduplication(): void
    {
        $unit = $this->createUnit();
        $user1 = $this->createUser($unit, 'user1@example.com', 'user1');
        $user2 = $this->createUser($unit, 'user2@example.com', 'user2');
        $server = $this->createServer($unit);

        $this->registerServer($server);

        $serverUser = $this->createServerUser($server, 'testuser');
        $serverUser->addAllowedUser($user1);
        $serverUser->addAllowedUser($user2);
        $this->entityManager->flush();

        // Both users have the same SSH key
        $samePublicKey = 'ssh-rsa AAAAB3NzaC1yc2EAAAADAQABAAABgQC7vq same@example.com';
        $this->createSshKey($user1, $samePublicKey);
        $this->createSshKey($user2, $samePublicKey);

        $this->entityManager->clear();

        $this->client->request('GET', '/api/ssh-keys/' . $server->getId()->toString() . '/testuser');

        $this->assertResponseStatusCodeSame(200);

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('keys', $response);
        $this->assertCount(1, $response['keys']); // Should be deduplicated
        $this->assertEquals($samePublicKey, $response['keys'][0]);
    }

    private function clearDatabase(): void
    {
        $this->entityManager->createQuery('DELETE FROM Shellock\Entity\SshKey')->execute();
        $this->entityManager->createQuery('DELETE FROM Shellock\Entity\ServerUser')->execute();
        $this->entityManager->createQuery('DELETE FROM Shellock\Entity\Server')->execute();
        $this->entityManager->createQuery('DELETE FROM Shellock\Entity\User')->execute();
        $this->entityManager->createQuery('DELETE FROM Shellock\Entity\Unit')->execute();
    }

    private function createUnit(string $name = 'Test Unit'): Unit
    {
        $unit = new Unit();
        $unit->setName($name);

        $this->entityManager->persist($unit);
        $this->entityManager->flush();

        return $unit;
    }

    private function createUser(Unit $unit, string $email = 'test@example.com', string $username = 'testuser'): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setUsername($username);
        $user->setUnit($unit);

        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $hashedPassword = $passwordHasher->hashPassword($user, 'password123');
        $user->setPassword($hashedPassword);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function createServer(Unit $unit, string $hostname = 'test.example.com'): Server
    {
        $server = new Server();
        $server->setHostname($hostname);
        $server->setUnit($unit);

        $this->entityManager->persist($server);
        $this->entityManager->flush();

        return $server;
    }

    private function registerServer(Server $server): void
    {
        $server->setIsRegistered(true);
        $this->entityManager->flush();
    }

    private function createServerUser(Server $server, string $username): ServerUser
    {
        $serverUser = new ServerUser();
        $serverUser->setUsername($username);
        $serverUser->setServer($server);

        $this->entityManager->persist($serverUser);
        $this->entityManager->flush();

        return $serverUser;
    }

    private function createSshKey(User $user, string $publicKey): SshKey
    {
        $sshKey = new SshKey();
        $sshKey->setName('Test Key');
        $sshKey->setPublicKey($publicKey);
        $sshKey->setUser($user);

        $this->entityManager->persist($sshKey);
        $this->entityManager->flush();

        return $sshKey;
    }
}
