<?php

namespace Shellock\Controller\AuditLog;

use Shellock\Service\AuditLogService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/audit-logs', name: 'api_audit_logs_')]
class ApiController extends AbstractController
{
    public function __construct(
        private AuditLogService $auditLogService
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(['error' => 'Authentication required'], 401);
            }

            $limit = min((int) $request->query->get('limit', 100), 1000);
            $offset = max((int) $request->query->get('offset', 0), 0);
            $action = $request->query->get('action');
            $resourceType = $request->query->get('resourceType');
            $userId = $request->query->get('userId');
            $severity = $request->query->get('severity');

            $startDate = null;
            $endDate = null;

            if ($request->query->get('startDate')) {
                $startDate = new \DateTime($request->query->get('startDate'));
            }

            if ($request->query->get('endDate')) {
                $endDate = new \DateTime($request->query->get('endDate'));
            }

            $auditLogs = $this->auditLogService->getAuditLogs(
                $user,
                $limit,
                $offset,
                $action,
                $resourceType,
                $userId,
                $startDate,
                $endDate,
                $severity
            );

            $totalCount = $this->auditLogService->getAuditLogCount(
                $user,
                $action,
                $resourceType,
                $userId,
                $startDate,
                $endDate,
                $severity
            );

            return new JsonResponse([
                'auditLogs' => $auditLogs,
                'pagination' => [
                    'total' => $totalCount,
                    'limit' => $limit,
                    'offset' => $offset,
                    'hasMore' => ($offset + $limit) < $totalCount
                ],
                'debug' => [
                    'userId' => $user->getId(),
                    'unitId' => $user->getUnit()->getId(),
                    'hasPermission' => $user->hasPermission('view_audit_logs'),
                    'filters' => [
                        'action' => $action,
                        'resourceType' => $resourceType,
                        'userId' => $userId,
                        'startDate' => $startDate?->format('Y-m-d'),
                        'endDate' => $endDate?->format('Y-m-d'),
                        'severity' => $severity
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/filters/actions', name: 'actions', methods: ['GET'])]
    public function getAvailableActions(): JsonResponse
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(['error' => 'Authentication required'], 401);
            }

            $actions = $this->auditLogService->getAvailableActions($user);

            return new JsonResponse(['actions' => $actions]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/filters/resource-types', name: 'resource_types', methods: ['GET'])]
    public function getAvailableResourceTypes(): JsonResponse
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(['error' => 'Authentication required'], 401);
            }

            $resourceTypes = $this->auditLogService->getAvailableResourceTypes($user);

            return new JsonResponse(['resourceTypes' => $resourceTypes]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/export', name: 'export', methods: ['GET'])]
    public function export(Request $request): JsonResponse
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(['error' => 'Authentication required'], 401);
            }

            // Restrict export to admins or users with special permission
            if (!$user->hasPermission('export_audit_logs')) {
                return new JsonResponse(['error' => 'Insufficient permissions to export audit logs'], 403);
            }

            $action = $request->query->get('action');
            $resourceType = $request->query->get('resourceType');
            $userId = $request->query->get('userId');
            $severity = $request->query->get('severity');

            $startDate = null;
            $endDate = null;

            if ($request->query->get('startDate')) {
                $startDate = new \DateTime($request->query->get('startDate'));
            }

            if ($request->query->get('endDate')) {
                $endDate = new \DateTime($request->query->get('endDate'));
            }

            // Export limit to prevent performance issues
            $limit = min((int) $request->query->get('limit', 10000), 50000);

            $auditLogs = $this->auditLogService->getAuditLogs(
                $user,
                $limit,
                0,
                $action,
                $resourceType,
                $userId,
                $startDate,
                $endDate,
                $severity
            );

            return new JsonResponse([
                'auditLogs' => $auditLogs,
                'exportedAt' => (new \DateTime())->format('Y-m-d H:i:s'),
                'exportedBy' => $user->getUsername(),
                'filters' => array_filter([
                    'action' => $action,
                    'resourceType' => $resourceType,
                    'userId' => $userId,
                    'severity' => $severity,
                    'startDate' => $startDate?->format('Y-m-d'),
                    'endDate' => $endDate?->format('Y-m-d'),
                ])
            ]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/statistics', name: 'statistics', methods: ['GET'])]
    public function getStatistics(Request $request): JsonResponse
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(['error' => 'Authentication required'], 401);
            }

            if (!$user->hasPermission('view_audit_logs')) {
                return new JsonResponse(['error' => 'Insufficient permissions to view audit logs'], 403);
            }

            $days = min((int) $request->query->get('days', 7), 90);
            $startDate = new \DateTime('-' . $days . ' days');
            $endDate = new \DateTime();

            // Get counts by severity
            $severityStats = [];
            $severities = ['low', 'info', 'warning', 'high', 'critical'];

            foreach ($severities as $severity) {
                $count = $this->auditLogService->getAuditLogCount(
                    $user,
                    null,
                    null,
                    null,
                    $startDate,
                    $endDate,
                    $severity
                );
                $severityStats[$severity] = $count;
            }

            // Get counts by resource type
            $resourceTypes = $this->auditLogService->getAvailableResourceTypes($user);
            $resourceTypeStats = [];

            foreach ($resourceTypes as $resourceType) {
                $count = $this->auditLogService->getAuditLogCount(
                    $user,
                    null,
                    $resourceType,
                    null,
                    $startDate,
                    $endDate
                );
                $resourceTypeStats[$resourceType] = $count;
            }

            $totalCount = $this->auditLogService->getAuditLogCount(
                $user,
                null,
                null,
                null,
                $startDate,
                $endDate
            );

            return new JsonResponse([
                'statistics' => [
                    'total' => $totalCount,
                    'period' => [
                        'days' => $days,
                        'startDate' => $startDate->format('Y-m-d'),
                        'endDate' => $endDate->format('Y-m-d')
                    ],
                    'bySeverity' => $severityStats,
                    'byResourceType' => $resourceTypeStats
                ]
            ]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/debug', name: 'debug', methods: ['GET'])]
    public function debug(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return new JsonResponse(['error' => 'Authentication required'], 401);
        }

        return new JsonResponse([
            'user' => $user->getUsername(),
            'userId' => $user->getId(),
            'unitId' => $user->getUnit()->getId(),
            'permissions' => $user->getPermissions(),
            'hasViewPermission' => $user->hasPermission('view_audit_logs')
        ]);
    }

    #[Route('/{auditLogId}', name: 'show', methods: ['GET'])]
    public function show(string $auditLogId): JsonResponse
    {
        try {
            $user = $this->getUser();
            if (!$user) {
                return new JsonResponse(['error' => 'Authentication required'], 401);
            }

            $auditLog = $this->auditLogService->getAuditLogById($user, $auditLogId);

            return new JsonResponse(['auditLog' => $auditLog]);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }
}
