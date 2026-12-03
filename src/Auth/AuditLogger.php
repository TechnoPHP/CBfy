<?php
declare(strict_types=1);

namespace App\Auth;

use App\Core\RequestContext;
use App\Tenancy\TenantContextHolder;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * Writes audit_events in the active tenant's database.
 *
 * Never records passwords, tokens or other secrets: metadata keys that look like secrets are
 * dropped. A failed audit write is logged and does not fail the user's action (the action has
 * already happened; refusing it afterwards would not undo it).
 */
final class AuditLogger
{
    private const SECRET_KEY_PATTERN = '/pass|token|secret|hash|cookie|session/i';

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $action Dotted action, e.g. `staff.login.succeeded`.
     * @param string|null $targetType Target type, e.g. `staff_user`.
     * @param string|int|null $targetId Target id.
     * @param array<string, mixed> $metadata Extra, client-safe details.
     * @return void
     */
    public function record(
        Actor $actor,
        string $action,
        ?string $targetType = null,
        string|int|null $targetId = null,
        array $metadata = [],
    ): void {
        $clean = [];
        foreach ($metadata as $key => $value) {
            if (!preg_match(self::SECRET_KEY_PATTERN, $key)) {
                $clean[$key] = $value;
            }
        }
        try {
            $table = TableRegistry::getTableLocator()->get('AuditEvents');
            $table->saveOrFail($table->newEntity([
                'occurred_at' => DateTime::now(),
                'actor_type' => $actor->type,
                'actor_ref' => $actor->ref,
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId === null ? null : (string)$targetId,
                'ip' => $actor->ip,
                'request_id' => RequestContext::requestId(),
                'metadata' => $clean === [] ? null : $clean,
            ], ['accessibleFields' => ['*' => true]]));
        } catch (Throwable $e) {
            Log::error('Audit event could not be written', [
                'action' => $action,
                'tenant_uuid' => TenantContextHolder::current()?->uuid,
                'cause' => $e::class,
            ]);
        }
    }
}
