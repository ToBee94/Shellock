<?php

namespace Shellock\Tests\Integration\Controller\User;

use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Tests\DatabaseTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[CoversClass(\Shellock\Controller\User\ApiController::class)]
class ApiControllerTest extends WebTestCase
{
    use DatabaseTestTrait;

    private $client;
    private User $testUser;
    private Unit $testUnit;
    private UserPasswordHasherInterface $passwordHasher;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->initializeDatabase();
        $this->passwordHasher = $this->getContainer()->get(UserPasswordHasherInterface::class);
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

        // Create test user with manage_users permission
        $this->testUser = new User();
        $this->testUser->setEmail('test@example.com');
        $this->testUser->setUsername('testuser');
        $this->testUser->setPassword($this->passwordHasher->hashPassword($this->testUser, 'password123'));
        $this->testUser->setUnit($this->testUnit);
        $this->testUser->setPermissions(['manage_users']);
        $entityManager->persist($this->testUser);

        $entityManager->flush();
    }

    private function authenticateUser(): void
    {
        $this->client->loginUser($this->testUser);
    }

    #[Test]
    public function listUsersRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/users');

        $this->assertResponseStatusCodeSame(Response::HTTP_FOUND); // Redirect to login
    }

    #[Test]
    public function listUsersWithoutPermissionReturnsForbidden(): void
    {
        // Create user without manage_users permission
        $entityManager = $this->getEntityManager();
        $userWithoutPermission = new User();
        $userWithoutPermission->setEmail('noperm@example.com');
        $userWithoutPermission->setUsername('nopermuser');
        $userWithoutPermission->setPassword($this->passwordHasher->hashPassword($userWithoutPermission, 'password123'));
        $userWithoutPermission->setUnit($this->testUnit);
        $userWithoutPermission->setPermissions([]);
        $entityManager->persist($userWithoutPermission);
        $entityManager->flush();

        $this->client->loginUser($userWithoutPermission);
        $this->client->request('GET', '/api/users');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Insufficient permissions to manage users', $data['error']);
    }

    #[Test]
    public function listUsersReturnsUsersForUnit(): void
    {
        $this->authenticateUser();

        $this->client->request('GET', '/api/users');

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertArrayHasKey('users', $data);
        $this->assertCount(1, $data['users']); // Just our test user
        $this->assertEquals('testuser', $data['users'][0]['username']);
        $this->assertEquals('test@example.com', $data['users'][0]['email']);
        $this->assertEquals(['manage_users'], $data['users'][0]['permissions']);
    }

    #[Test]
    public function createUserRequiresMandatoryFields(): void
    {
        $this->authenticateUser();

        $this->client->request('POST', '/api/users', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['email' => 'incomplete@example.com']));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Missing required fields', $data['error']);
    }

    #[Test]
    public function createUserSuccessfully(): void
    {
        $this->authenticateUser();

        $requestData = [
            'email' => 'newuser@example.com',
            'username' => 'newuser',
            'password' => 'newpassword123',
            'permissions' => ['manage_servers']
        ];

        $this->client->request('POST', '/api/users', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($requestData));

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $data = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertEquals('User created successfully', $data['message']);
        $this->assertArrayHasKey('userId', $data);

        // Verify user was created in database
        $entityManager = $this->getEntityManager();
        $newUser = $entityManager->getRepository(User::class)
            ->findOneBy(['email' => 'newuser@example.com']);

        $this->assertNotNull($newUser);
        $this->assertEquals('newuser', $newUser->getUsername());
        $this->assertEquals($this->testUnit, $newUser->getUnit());
        $this->assertEquals(['manage_servers'], $newUser->getPermissions());
    }

    #[Test]
    public function changePasswordWithIncorrectCurrentPasswordReturnsBadRequest(): void
    {
        $this->authenticateUser();

        $requestData = [
            'currentPassword' => 'wrongpassword',
            'newPassword' => 'newpassword123'
        ];

        $this->client->request('PUT', '/api/users/change-password', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($requestData));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Current password is incorrect', $data['error']);
    }

    #[Test]
    public function changePasswordWithTooShortPasswordReturnsBadRequest(): void
    {
        $this->authenticateUser();

        $requestData = [
            'currentPassword' => 'password123',
            'newPassword' => 'short'
        ];

        $this->client->request('PUT', '/api/users/change-password', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($requestData));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('New password must be at least 8 characters long', $data['error']);
    }

    #[Test]
    public function changePasswordSuccessfully(): void
    {
        $this->authenticateUser();

        $requestData = [
            'currentPassword' => 'password123',
            'newPassword' => 'newpassword456'
        ];

        $this->client->request('PUT', '/api/users/change-password', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($requestData));

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Password changed successfully', $data['message']);

        // Verify password was actually changed
        $entityManager = $this->getEntityManager();
        $entityManager->refresh($this->testUser);

        $this->assertTrue($this->passwordHasher->isPasswordValid($this->testUser, 'newpassword456'));
        $this->assertFalse($this->passwordHasher->isPasswordValid($this->testUser, 'password123'));
    }

    #[Test]
    public function updateUserSuccessfully(): void
    {
        $this->authenticateUser();

        // Create another user to update
        $entityManager = $this->getEntityManager();
        $userToUpdate = new User();
        $userToUpdate->setEmail('update@example.com');
        $userToUpdate->setUsername('updateuser');
        $userToUpdate->setPassword($this->passwordHasher->hashPassword($userToUpdate, 'password123'));
        $userToUpdate->setUnit($this->testUnit);
        $userToUpdate->setPermissions([]);
        $entityManager->persist($userToUpdate);
        $entityManager->flush();

        $userId = $userToUpdate->getId()->toString();

        $requestData = [
            'username' => 'updatedusername',
            'email' => 'updated@example.com',
            'permissions' => ['manage_servers', 'manage_ssh_keys']
        ];

        $this->client->request('PUT', '/api/users/' . $userId, [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($requestData));

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('User updated successfully', $data['message']);

        // Verify user was updated
        $entityManager->refresh($userToUpdate);
        $this->assertEquals('updatedusername', $userToUpdate->getUsername());
        $this->assertEquals('updated@example.com', $userToUpdate->getEmail());
        $this->assertEquals(['manage_servers', 'manage_ssh_keys'], $userToUpdate->getPermissions());
    }

    #[Test]
    public function deleteUserSuccessfully(): void
    {
        $this->authenticateUser();

        // Create another user to delete
        $entityManager = $this->getEntityManager();
        $userToDelete = new User();
        $userToDelete->setEmail('delete@example.com');
        $userToDelete->setUsername('deleteuser');
        $userToDelete->setPassword($this->passwordHasher->hashPassword($userToDelete, 'password123'));
        $userToDelete->setUnit($this->testUnit);
        $userToDelete->setPermissions([]);
        $entityManager->persist($userToDelete);
        $entityManager->flush();

        $userId = $userToDelete->getId()->toString();

        $this->client->request('DELETE', '/api/users/' . $userId);

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('User deleted successfully', $data['message']);

        // Verify user was deleted
        $entityManager->clear();
        $deletedUser = $entityManager->getRepository(User::class)->find($userId);
        $this->assertNull($deletedUser);
    }

    #[Test]
    public function deleteOwnAccountReturnsBadRequest(): void
    {
        $this->authenticateUser();

        $userId = $this->testUser->getId()->toString();

        $this->client->request('DELETE', '/api/users/' . $userId);

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Cannot delete your own account', $data['error']);
    }

    #[Test]
    public function showUserReturnsUserDetails(): void
    {
        $this->authenticateUser();

        $userId = $this->testUser->getId()->toString();

        $this->client->request('GET', '/api/users/' . $userId);

        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);

        $this->assertEquals($userId, $data['id']);
        $this->assertEquals('testuser', $data['username']);
        $this->assertEquals('test@example.com', $data['email']);
        $this->assertEquals(['manage_users'], $data['permissions']);
        $this->assertArrayHasKey('unit', $data);
        $this->assertEquals('Test Unit', $data['unit']['name']);
    }

    #[Test]
    public function showNonExistentUserReturnsNotFound(): void
    {
        $this->authenticateUser();

        $this->client->request('GET', '/api/users/00000000-0000-0000-0000-000000000000');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('User not found', $data['error']);
    }

    #[Test]
    public function showOtherUserWithoutPermissionReturnsForbidden(): void
    {
        // Create user without manage_users permission
        $entityManager = $this->getEntityManager();
        $userWithoutPermission = new User();
        $userWithoutPermission->setEmail('noperm@example.com');
        $userWithoutPermission->setUsername('nopermuser');
        $userWithoutPermission->setPassword($this->passwordHasher->hashPassword($userWithoutPermission, 'password123'));
        $userWithoutPermission->setUnit($this->testUnit);
        $userWithoutPermission->setPermissions([]);
        $entityManager->persist($userWithoutPermission);
        $entityManager->flush();

        $this->client->loginUser($userWithoutPermission);

        // Try to view the test user (different user)
        $this->client->request('GET', '/api/users/' . $this->testUser->getId()->toString());

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertEquals('Insufficient permissions to view user details', $data['error']);
    }
}