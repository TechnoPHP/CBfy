<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Controller\Api\V1\AuthenticatedApiController;
use Cake\Http\Response;

/**
 * GET /api/v1/admin/audit-events?action=&actor_type=&page=&per_page= (audit.view, Super Admin
 * only). Newest first. Metadata never contains secrets (AuditLogger drops them).
 */
class AuditEventsController extends AuthenticatedApiController
{
    /**
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $this->request->allowMethod(['get']);
        [$page, $perPage] = $this->paging();
        $query = $this->fetchTable('AuditEvents')->find()
            ->orderBy(['occurred_at' => 'DESC', 'id' => 'DESC'])
            ->disableHydration();
        $action = $this->request->getQuery('action');
        if (is_string($action) && $action !== '') {
            $query->where(['action LIKE' => str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $action) . '%']);
        }
        $actorType = $this->request->getQuery('actor_type');
        if (is_string($actorType) && $actorType !== '') {
            $query->where(['actor_type' => $actorType]);
        }
        $total = $query->count();
        $items = [];
        foreach ($query->limit($perPage)->page($page)->all() as $row) {
            $items[] = [
                'id' => (int)$row['id'],
                'occurred_at' => $row['occurred_at']?->toIso8601String(),
                'actor_type' => $row['actor_type'],
                'actor_ref' => $row['actor_ref'],
                'action' => $row['action'],
                'target_type' => $row['target_type'],
                'target_id' => $row['target_id'],
                'ip' => $row['ip'],
                'request_id' => $row['request_id'],
                'metadata' => $row['metadata'],
            ];
        }

        return $this->respondPage($items, $total, $page, $perPage);
    }
}
