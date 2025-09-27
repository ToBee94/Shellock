<?php

namespace Shellock\Tests;

use Doctrine\ORM\EntityManagerInterface;

trait DatabaseTestTrait
{
    protected ?EntityManagerInterface $entityManager = null;

    protected function initializeDatabase(): void
    {
        // Use the kernel that was already booted by createClient()
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->createSchema();
        $this->cleanDatabase();
    }

    protected function getEntityManager(): EntityManagerInterface
    {
        if (!$this->entityManager) {
            $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        }
        return $this->entityManager;
    }

    protected function tearDownDatabase(): void
    {
        if ($this->entityManager && $this->entityManager->isOpen()) {
            $this->entityManager->close();
        }
        $this->entityManager = null;
    }

    protected function createSchema(): void
    {
        if (!$this->entityManager) {
            return;
        }

        $connection = $this->entityManager->getConnection();

        // Check if we need to create the schema
        $schemaManager = $connection->createSchemaManager();
        $tables = $schemaManager->listTableNames();

        if (empty($tables)) {
            // Create schema directly from metadata instead of migrations since we have no migration files
            $schemaTool = new \Doctrine\ORM\Tools\SchemaTool($this->entityManager);
            $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
            $schemaTool->createSchema($metadata);
        }
    }

    protected function cleanDatabase(): void
    {
        if (!$this->entityManager) {
            return;
        }

        $connection = $this->entityManager->getConnection();

        try {
            // Disable foreign key checks temporarily
            if ($connection->getDatabasePlatform()->getName() === 'mysql') {
                $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
            } elseif ($connection->getDatabasePlatform()->getName() === 'sqlite') {
                $connection->executeStatement('PRAGMA foreign_keys = OFF');
            }

            // Clean tables in correct order to respect foreign key constraints
            $this->entityManager->createQuery('DELETE FROM Shellock\Entity\AuditLog')->execute();
            $this->entityManager->createQuery('DELETE FROM Shellock\Entity\SshKey')->execute();
            $this->entityManager->createQuery('DELETE FROM Shellock\Entity\ServerUser')->execute();
            $this->entityManager->createQuery('DELETE FROM Shellock\Entity\Server')->execute();
            $this->entityManager->createQuery('DELETE FROM Shellock\Entity\User')->execute();
            $this->entityManager->createQuery('DELETE FROM Shellock\Entity\Unit')->execute();

            // Re-enable foreign key checks
            if ($connection->getDatabasePlatform()->getName() === 'mysql') {
                $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
            } elseif ($connection->getDatabasePlatform()->getName() === 'sqlite') {
                $connection->executeStatement('PRAGMA foreign_keys = ON');
            }

            // Clear entity manager
            $this->entityManager->clear();
        } catch (\Exception $e) {
            // If the approach above fails, try individual table truncation
            try {
                $tables = ['audit_logs', 'ssh_keys', 'server_users', 'servers', 'users', 'units'];
                foreach ($tables as $table) {
                    try {
                        $connection->executeStatement("DELETE FROM {$table}");
                    } catch (\Exception $tableException) {
                        // Table might not exist yet, ignore
                    }
                }
                $this->entityManager->clear();
            } catch (\Exception $fallbackException) {
                // Final fallback - just clear the entity manager
                $this->entityManager->clear();
            }
        }
    }
}