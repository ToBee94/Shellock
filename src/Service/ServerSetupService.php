<?php

namespace Shellock\Service;

use Shellock\Entity\Server;
use Doctrine\ORM\EntityManagerInterface;

class ServerSetupService
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function getServerByRegistrationCode(string $registrationCode): ?Server
    {
        return $this->entityManager->getRepository(Server::class)
            ->findOneBy(['registrationCode' => $registrationCode]);
    }

    public function generateSetupScript(string $registrationCode, string $backendUrl, ?string $expectedHostname = null): string
    {
        $hostnameCheck = $expectedHostname ? "EXPECTED_HOSTNAME=\"$expectedHostname\"" : "EXPECTED_HOSTNAME=\"\"";

        $scriptTemplate = file_get_contents(__DIR__ . '/../Resources/scripts/setup-template.sh');

        return str_replace([
            '{{REGISTRATION_CODE}}',
            '{{BACKEND_URL}}',
            '{{HOSTNAME_CHECK}}'
        ], [
            $registrationCode,
            $backendUrl,
            $hostnameCheck
        ], $scriptTemplate);
    }

    public function completeServerRegistration(Server $server, string $hostname): void
    {
        $server->setHostname($hostname);
        $server->setRegisteredAt(new \DateTime());
        $server->setIsRegistered(true);

        $this->entityManager->persist($server);
        $this->entityManager->flush();
    }
}