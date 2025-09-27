<?php

namespace Shellock\Tests\Integration\Controller\Server;

use Shellock\Entity\Server;
use Shellock\Entity\ServerUser;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Tests\DatabaseTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(\Shellock\Controller\Server\ApiController::class)]
class ApiControllerTest extends WebTestCase
{
    use DatabaseTestTrait;

    private $client;
    private User $testUser;
    private User $testUserWithoutPermissions;
    private Unit $testUnit;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->initializeDatabase();
        $this->setupTestData();
    }

    private function setupTestData(): void
    {
        $entityManager = $this->getEntityManager();

        // Create test unit
        $this->testUnit = new Unit();
        $this->testUnit->setName('Test Unit');
        $this->testUnit->setDescription('Test Description');
        $entityManager->persist($this->testUnit);

        // Create test user with permissions
        $this->testUser = new User();
        $this->testUser->setEmail('test@example.com');
        $this->testUser->setUsername('testuser');
        $this->testUser->setPassword('$2y$13$hashed_password'); // Mock hashed password
        $this->testUser->setUnit($this->testUnit);
        $this->testUser->setPermissions(['manage_servers']);
        $entityManager->persist($this->testUser);

        // Create test user without permissions
        $this->testUserWithoutPermissions = new User();
        $this->testUserWithoutPermissions->setEmail('noperm@example.com');
        $this->testUserWithoutPermissions->setUsername('nopermuser');
        $this->testUserWithoutPermissions->setPassword('$2y$13$hashed_password'); // Mock hashed password
        $this->testUserWithoutPermissions->setUnit($this->testUnit);
        $this->testUserWithoutPermissions->setPermissions([]); // No permissions
        $entityManager->persist($this->testUserWithoutPermissions);

        $entityManager->flush();
    }

    private function authenticateUser(): void
    {
        $this->client->loginUser($this->testUser);
    }

    private function authenticateUserWithoutPermissions(): void
    {
        $this->client->loginUser($this->testUserWithoutPermissions);
    }

    #[Test]
    public function listServersRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/servers');

        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND); // Redirect to login
    }

    #[Test]
    public function listServersWithoutPermissionReturnsForbidden(): void
    {
        // Create user without manage_servers permission
        $entityManager = $this->getEntityManager();
        $userWithoutPermission = new User();
        $userWithoutPermission->setEmail('noperm2@example.com');
        $userWithoutPermission->setUsername('nopermuser2');
        $userWithoutPermission->setPassword('$2y$13$hashed_password');
        $userWithoutPermission->setUnit($this->testUnit);
        $userWithoutPermission->setPermissions([]);
        $entityManager->persist($userWithoutPermission);
        $entityManager->flush();

        $this->client->loginUser($userWithoutPermission);
        $this->client->request('GET', '/api/servers');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJson($this->client->getResponse()->getContent());

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Insufficient permissions to manage servers', $data['error']);
    }

    #[Test]
    public function listServersReturnsEmptyArrayWhenNoServers(): void
    {
        $this->authenticateUser();
        $this->client->request('GET', '/api/servers');

        $this->assertResponseIsSuccessful();
        $this->assertJson($this->client->getResponse()->getContent());

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('servers', $data);
        $this->assertIsArray($data['servers']);
        $this->assertEmpty($data['servers']);
    }

    #[Test]
    public function listServersReturnsServersForUnit(): void
    {
        $this->authenticateUser();

        // Create a server for the test unit
        $entityManager = $this->getEntityManager();
        $server = new Server();
        $server->setHostname('test-server.example.com');
        $server->setDescription('Test Server');
        $server->setUnit($this->testUnit);
        $entityManager->persist($server);
        $entityManager->flush();

        $this->client->request('GET', '/api/servers');

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertArrayHasKey('servers', $data);
        $this->assertCount(1, $data['servers']);
        $this->assertEquals('test-server.example.com', $data['servers'][0]['hostname']);
        $this->assertEquals('Test Server', $data['servers'][0]['description']);
        $this->assertFalse($data['servers'][0]['isRegistered']);
        $this->assertNotEmpty($data['servers'][0]['registrationCode']);
    }

    #[Test]
    public function createServerRequiresHostname(): void
    {
        $this->authenticateUser();

        $this->client->request('POST', '/api/servers', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([]));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Hostname is required', $data['error']);
    }

    #[Test]
    public function createServerSuccessfully(): void
    {
        $this->authenticateUser();

        $requestData = [
            'hostname' => 'new-server.example.com',
            'description' => 'New Test Server'
        ];

        $this->client->request('POST', '/api/servers', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($requestData));

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $data = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertEquals('Server created successfully', $data['message']);
        $this->assertArrayHasKey('serverId', $data);
        $this->assertArrayHasKey('registrationCode', $data);

        // Verify server was created in database
        $entityManager = $this->getEntityManager();
        $server = $entityManager->getRepository(Server::class)
            ->findOneBy(['hostname' => 'new-server.example.com']);

        $this->assertNotNull($server);
        $this->assertEquals('New Test Server', $server->getDescription());
        $this->assertEquals($this->testUnit, $server->getUnit());
        $this->assertFalse($server->isRegistered());
    }

    #[Test]
    public function createServerWithDuplicateHostnameReturnsConflict(): void
    {
        $this->authenticateUser();

        // Create existing server
        $entityManager = $this->getEntityManager();
        $existingServer = new Server();
        $existingServer->setHostname('existing-server.example.com');
        $existingServer->setUnit($this->testUnit);
        $entityManager->persist($existingServer);
        $entityManager->flush();

        $requestData = [
            'hostname' => 'existing-server.example.com',
            'description' => 'Duplicate Server'
        ];

        $this->client->request('POST', '/api/servers', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($requestData));

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Server with this hostname already exists', $data['error']);
    }

    #[Test]
    public function showServerReturnsNotFoundForInvalidId(): void
    {
        $this->authenticateUser();

        $this->client->request('GET', '/api/servers/00000000-0000-0000-0000-000000000000');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Server not found', $data['error']);
    }

    #[Test]
    public function showServerReturnsServerDetails(): void
    {
        $this->authenticateUser();

        // Create a server
        $entityManager = $this->getEntityManager();
        $server = new Server();
        $server->setHostname('detail-server.example.com');
        $server->setDescription('Server for details test');
        $server->setUnit($this->testUnit);
        $entityManager->persist($server);
        $entityManager->flush();

        $this->client->request('GET', '/api/servers/' . $server->getId()->toString());

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertArrayHasKey('server', $data);
        $this->assertArrayHasKey('serverUsers', $data);
        $this->assertArrayHasKey('userAccess', $data);

        $serverData = $data['server'];
        $this->assertEquals('detail-server.example.com', $serverData['hostname']);
        $this->assertEquals('Server for details test', $serverData['description']);
        $this->assertFalse($serverData['isRegistered']);
    }

    #[Test]
    public function deleteServerSuccessfully(): void
    {
        $this->authenticateUser();

        // Create a server to delete
        $entityManager = $this->getEntityManager();
        $server = new Server();
        $server->setHostname('delete-server.example.com');
        $server->setUnit($this->testUnit);
        $entityManager->persist($server);
        $entityManager->flush();

        $serverId = $server->getId()->toString();

        $this->client->request('DELETE', '/api/servers/' . $serverId);

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Server deleted successfully', $data['message']);

        // Verify server was deleted from database
        $entityManager->clear();
        $deletedServer = $entityManager->getRepository(Server::class)->find($serverId);
        $this->assertNull($deletedServer);
    }

    #[Test]
    public function registerServerWithInvalidCodeReturnsNotFound(): void
    {
        $this->client->request('POST', '/api/servers/register/invalid-code', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['hostname' => 'test.example.com']));

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Invalid registration code', $data['error']);
    }

    #[Test]
    public function registerServerSuccessfully(): void
    {
        // Create unregistered server
        $entityManager = $this->getEntityManager();
        $server = new Server();
        $server->setHostname('register-server.example.com');
        $server->setUnit($this->testUnit);
        $entityManager->persist($server);
        $entityManager->flush();

        $registrationCode = $server->getRegistrationCode();

        $this->client->request('POST', '/api/servers/register/' . $registrationCode, [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['hostname' => 'updated-hostname.example.com']));

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertEquals('Server registered successfully', $data['message']);
        $this->assertEquals($server->getId()->toString(), $data['serverId']);

        // Verify server was updated
        $entityManager->refresh($server);
        $this->assertTrue($server->isRegistered());
        $this->assertEquals('updated-hostname.example.com', $server->getHostname());
        $this->assertNotNull($server->getLastSeen());

        // Verify default root user was created
        $serverUsers = $server->getServerUsers();
        $this->assertCount(1, $serverUsers);
        $this->assertEquals('root', $serverUsers->first()->getUsername());
    }

    #[Test]
    public function registerAlreadyRegisteredServerReturnsConflict(): void
    {
        // Create already registered server
        $entityManager = $this->getEntityManager();
        $server = new Server();
        $server->setHostname('already-registered.example.com');
        $server->setUnit($this->testUnit);
        $server->setIsRegistered(true);
        $entityManager->persist($server);
        $entityManager->flush();

        $registrationCode = $server->getRegistrationCode();

        $this->client->request('POST', '/api/servers/register/' . $registrationCode, [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['hostname' => 'test.example.com']));

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Server already registered', $data['error']);
    }

    #[Test]
    public function deleteServerUserSuccessfully(): void
    {
        $this->authenticateUser();

        // Create a server
        $server = new Server();
        $server->setHostname('test-server.example.com');
        $server->setUnit($this->testUnit);
        $server->setIsRegistered(true);
        $this->entityManager->persist($server);

        // Create a server user
        $serverUser = new ServerUser();
        $serverUser->setUsername('testuser');
        $serverUser->setDescription('Test user');
        $serverUser->setServer($server);
        $this->entityManager->persist($serverUser);

        $this->entityManager->flush();

        $this->client->request(
            'DELETE',
            '/api/servers/' . $server->getId()->toString() . '/users/' . $serverUser->getId()->toString(),
            [],
            [],
            ['HTTP_Authorization' => 'Bearer ' . $this->authToken]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Server user deleted successfully', $data['message']);

        // Verify the server user was deleted
        $deletedServerUser = $this->entityManager->getRepository(ServerUser::class)
            ->find($serverUser->getId());
        $this->assertNull($deletedServerUser);
    }

    #[Test]
    public function deleteServerUserWithoutPermissionReturnsForbidden(): void
    {
        $this->authenticateUserWithoutPermissions();

        $this->client->request(
            'DELETE',
            '/api/servers/server-id/users/user-id',
            [],
            [],
            ['HTTP_Authorization' => 'Bearer ' . $this->authToken]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Insufficient permissions to manage servers', $data['error']);
    }

    #[Test]
    public function deleteServerUserNotFoundReturnsNotFound(): void
    {
        $this->authenticateUser();

        $this->client->request(
            'DELETE',
            '/api/servers/00000000-0000-0000-0000-000000000000/users/00000000-0000-0000-0000-000000000000',
            [],
            [],
            ['HTTP_Authorization' => 'Bearer ' . $this->authToken]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Server not found', $data['error']);
    }
}
