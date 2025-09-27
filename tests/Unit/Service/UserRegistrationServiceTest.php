<?php

namespace Shellock\Tests\Unit\Service;

use Shellock\DTO\UserRegistrationRequest;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Shellock\Service\UserRegistrationService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[CoversClass(UserRegistrationService::class)]
class UserRegistrationServiceTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private UserPasswordHasherInterface $passwordHasher;
    private ValidatorInterface $validator;
    private EntityRepository $userRepository;
    private UserRegistrationService $service;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->passwordHasher = $this->createMock(UserPasswordHasherInterface::class);
        $this->validator = $this->createMock(ValidatorInterface::class);
        $this->userRepository = $this->createMock(EntityRepository::class);

        $this->entityManager
            ->method('getRepository')
            ->with(User::class)
            ->willReturn($this->userRepository);

        $this->service = new UserRegistrationService(
            $this->entityManager,
            $this->passwordHasher,
            $this->validator
        );
    }

    public function testRegisterUserSuccess(): void
    {
        $request = new UserRegistrationRequest(
            'admin@example.com',
            'password123',
            'admin',
            'Test Company',
            'Test description'
        );

        // Mock no existing user
        $this->userRepository
            ->method('findOneBy')
            ->with(['email' => 'admin@example.com'])
            ->willReturn(null);

        // Mock password hashing
        $this->passwordHasher
            ->method('hashPassword')
            ->willReturn('hashed_password');

        // Mock validation success
        $this->validator
            ->method('validate')
            ->willReturn(new ConstraintViolationList());

        // Mock entity manager
        $this->entityManager
            ->expects($this->exactly(2))
            ->method('persist');

        $this->entityManager
            ->expects($this->once())
            ->method('flush');

        $response = $this->service->registerUser($request);

        $this->assertEquals('User registered successfully', $response->getMessage());
        $this->assertNotEmpty($response->getUserId());
        $this->assertNotEmpty($response->getUnitId());
    }

    public function testRegisterUserWithExistingEmail(): void
    {
        $request = new UserRegistrationRequest(
            'existing@example.com',
            'password123',
            'admin',
            'Test Company'
        );

        // Mock existing user
        $existingUser = new User();
        $this->userRepository
            ->method('findOneBy')
            ->with(['email' => 'existing@example.com'])
            ->willReturn($existingUser);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('User already exists');

        $this->service->registerUser($request);
    }

    public function testRegisterUserWithValidationErrors(): void
    {
        $request = new UserRegistrationRequest(
            'invalid-email',
            'short',
            '',
            ''
        );

        // Mock no existing user
        $this->userRepository
            ->method('findOneBy')
            ->willReturn(null);

        // Mock validation failure
        $violations = new ConstraintViolationList();
        $violations->add($this->createMock(\Symfony\Component\Validator\ConstraintViolationInterface::class));

        $this->validator
            ->method('validate')
            ->willReturnCallback(function ($object) use ($violations) {
                // Return violations for entity validation, empty for request validation
                if ($object instanceof User || $object instanceof Unit) {
                    return $violations;
                }
                return new ConstraintViolationList();
            });

        $this->passwordHasher
            ->method('hashPassword')
            ->willReturn('hashed_password');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation failed');

        $this->service->registerUser($request);
    }
}