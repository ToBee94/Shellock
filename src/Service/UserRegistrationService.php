<?php

namespace Shellock\Service;

use Shellock\DTO\UserRegistrationRequest;
use Shellock\DTO\UserRegistrationResponse;
use Shellock\Entity\Unit;
use Shellock\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class UserRegistrationService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher,
        private ValidatorInterface $validator
    ) {}

    public function registerUser(UserRegistrationRequest $request): UserRegistrationResponse
    {
        // Validate request
        $errors = $this->validator->validate($request);
        if (count($errors) > 0) {
            throw new \InvalidArgumentException('Validation failed: ' . (string) $errors);
        }

        // Check if user already exists
        $existingUser = $this->entityManager->getRepository(User::class)
            ->findOneBy(['email' => $request->email]);

        if ($existingUser) {
            throw new \DomainException('User already exists');
        }

        // Create new unit
        $unit = new Unit();
        $unit->setName($request->unitName);
        if ($request->unitDescription) {
            $unit->setDescription($request->unitDescription);
        }

        // Create new user as admin
        $user = new User();
        $user->setEmail($request->email);
        $user->setUsername($request->username);
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPermissions([
            'manage_users',
            'manage_servers',
            'manage_server_groups',
            'manage_ssh_keys',
            'view_audit_logs'
        ]);
        $user->setUnit($unit);

        // Hash password
        $hashedPassword = $this->passwordHasher->hashPassword($user, $request->password);
        $user->setPassword($hashedPassword);

        // Validate entities
        $unitErrors = $this->validator->validate($unit);
        $userErrors = $this->validator->validate($user);

        if (count($unitErrors) > 0 || count($userErrors) > 0) {
            $errorMessages = [];
            foreach ($unitErrors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            foreach ($userErrors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            throw new \InvalidArgumentException('Validation failed: ' . implode(', ', $errorMessages));
        }

        // Save to database
        $this->entityManager->persist($unit);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return new UserRegistrationResponse(
            'User registered successfully',
            $user->getId()->toString(),
            $unit->getId()->toString()
        );
    }
}