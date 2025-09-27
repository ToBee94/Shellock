<?php

namespace Shellock\Controller;

use Shellock\Service\ServerSetupService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/server-setup', name: 'api_server_setup_')]
class ServerSetupController extends AbstractController
{
    public function __construct(private ServerSetupService $serverSetupService) {}

    #[Route('/script/{registrationCode}', name: 'download_script', methods: ['GET'])]
    public function downloadSetupScript(string $registrationCode, Request $request): Response
    {
        // Find server by registration code
        $server = $this->serverSetupService->getServerByRegistrationCode($registrationCode);

        if (!$server) {
            return new Response('Invalid registration code', 404);
        }

        if ($server->isRegistered()) {
            return new Response('Server already registered', 409);
        }

        // Get backend URL from request
        $scheme = $request->isSecure() ? 'https' : 'http';
        $host = $request->getHost();
        $port = $request->getPort();
        $portString = ($port && $port !== 80 && $port !== 443) ? ":$port" : '';
        $backendUrl = "$scheme://$host$portString";

        // Generate the setup script
        $script = $this->serverSetupService->generateSetupScript(
            $registrationCode,
            $backendUrl,
            $server->getHostname()
        );

        $response = new Response($script);
        $response->headers->set('Content-Type', 'text/plain');
        $response->headers->set('Content-Disposition', 'attachment; filename="register-server.sh"');

        return $response;
    }

    #[Route('/register/{registrationCode}', name: 'register_server', methods: ['POST'])]
    public function registerServer(string $registrationCode, Request $request): Response
    {
        $server = $this->serverSetupService->getServerByRegistrationCode($registrationCode);

        if (!$server) {
            return $this->json(['error' => 'Invalid registration code'], 404);
        }

        if ($server->isRegistered()) {
            return $this->json(['error' => 'Server already registered'], 409);
        }

        $data = json_decode($request->getContent(), true);
        $hostname = $data['hostname'] ?? null;

        if (!$hostname) {
            return $this->json(['error' => 'Hostname is required'], 400);
        }

        // Mark server as registered and update hostname
        $this->serverSetupService->completeServerRegistration($server, $hostname);

        return $this->json([
            'serverId' => $server->getId()->toString(),
            'hostname' => $server->getHostname(),
            'message' => 'Server registered successfully'
        ]);
    }

    #[Route('/info/{registrationCode}', name: 'setup_info', methods: ['GET'])]
    public function getSetupInfo(string $registrationCode): Response
    {
        $server = $this->serverSetupService->getServerByRegistrationCode($registrationCode);

        if (!$server) {
            return $this->json(['error' => 'Invalid registration code'], 404);
        }

        return $this->json([
            'serverId' => $server->getId()->toString(),
            'hostname' => $server->getHostname(),
            'isRegistered' => $server->isRegistered(),
            'createdAt' => $server->getCreatedAt()->format('Y-m-d H:i:s'),
            'unit' => [
                'id' => $server->getUnit()->getId()->toString(),
                'name' => $server->getUnit()->getName()
            ]
        ]);
    }
}