<?php

namespace Shellock\Controller\AuditLog;

use Shellock\Entity\User;
use Shellock\Service\AuditLogService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class FrontendController extends AbstractController
{
    public function __construct(
        private AuditLogService $auditLogService
    ) {}

    #[Route('/audit-logs', name: 'audit_logs')]
    public function index(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        try {
            // Check permissions
            if (!$user->hasPermission('view_audit_logs')) {
                $this->addFlash('error', 'Insufficient permissions to view audit logs');
                return $this->redirectToRoute('dashboard');
            }

            // Get filter options
            $availableActions = $this->auditLogService->getAvailableActions($user);
            $availableResourceTypes = $this->auditLogService->getAvailableResourceTypes($user);

            return $this->render('audit_logs/index.html.twig', [
                'currentUser' => $user,
                'availableActions' => $availableActions,
                'availableResourceTypes' => $availableResourceTypes,
                'severityLevels' => ['low', 'info', 'warning', 'high', 'critical']
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('dashboard');
        }
    }

    #[Route('/audit-logs/statistics', name: 'audit_logs_statistics')]
    public function statistics(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        try {
            // Check permissions
            if (!$user->hasPermission('view_audit_logs')) {
                $this->addFlash('error', 'Insufficient permissions to view audit logs');
                return $this->redirectToRoute('dashboard');
            }

            return $this->render('audit_logs/statistics.html.twig', [
                'currentUser' => $user
            ]);
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('dashboard');
        }
    }

    #[Route('/audit-logs/{auditLogId}', name: 'audit_logs_show')]
    public function show(string $auditLogId): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        try {
            $auditLog = $this->auditLogService->getAuditLogById($user, $auditLogId);

            return $this->render('audit_logs/show.html.twig', [
                'auditLog' => $auditLog,
                'currentUser' => $user
            ]);
        } catch (\InvalidArgumentException $e) {
            throw $this->createNotFoundException('Audit log not found');
        } catch (\Exception $e) {
            $this->addFlash('error', $e->getMessage());
            return $this->redirectToRoute('audit_logs');
        }
    }
}