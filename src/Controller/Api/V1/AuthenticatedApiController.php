<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Auth\Actor;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Authentication\IdentityInterface;
use Cake\Http\Response;

/**
 * Base for /api/v1/admin and /api/v1/customer controllers (Phase 03): access to the signed-in
 * identity (set by the realm's AuthenticationMiddleware), the acting Actor, the client IP and
 * a paginated response helper.
 */
abstract class AuthenticatedApiController extends ApiController
{
    /**
     * @return array<string, mixed>|null Identity data, or null when signed out.
     */
    protected function identityData(): ?array
    {
        $identity = $this->request->getAttribute('identity');
        if ($identity === null) {
            return null;
        }
        $data = $identity instanceof IdentityInterface ? $identity->getOriginalData() : $identity;

        return is_array($data) ? $data : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function requireIdentityData(): array
    {
        return $this->identityData()
            ?? throw new ApiException(ErrorCode::UNAUTHENTICATED, 'Authentication is required.', 401);
    }

    /**
     * Identity as sent to the client (no session internals).
     *
     * @param array<string, mixed> $identity Identity.
     * @return array<string, mixed>
     */
    protected static function publicIdentity(array $identity): array
    {
        unset($identity['session'], $identity['id']);

        return $identity;
    }

    /**
     * @return string|null
     */
    protected function clientIp(): ?string
    {
        $ip = $this->request->clientIp();

        return $ip === '' ? null : $ip;
    }

    /**
     * @return \App\Auth\Actor The signed-in store admin as an actor.
     */
    protected function staffActor(): Actor
    {
        $identity = $this->requireIdentityData();
        $permissions = is_array($identity['permissions'] ?? null)
            ? array_values(array_map('strval', $identity['permissions']))
            : [];

        return Actor::staff(
            (int)$identity['id'],
            (string)($identity['role']['code'] ?? ''),
            $permissions,
            $this->clientIp(),
        );
    }

    /**
     * @param string $field Body field.
     * @return mixed
     */
    protected function input(string $field): mixed
    {
        return $this->request->getData($field);
    }

    /**
     * @return array{0: int, 1: int} [page, per_page]
     */
    protected function paging(): array
    {
        $page = max(1, (int)$this->request->getQuery('page', 1));
        $perPage = min(100, max(1, (int)$this->request->getQuery('per_page', 20)));

        return [$page, $perPage];
    }

    /**
     * @param list<mixed> $items Items.
     * @param int $total Total.
     * @param int $page Page.
     * @param int $perPage Per page.
     * @param array<string, mixed> $meta Extra meta (e.g. storage_ready, unread).
     * @return \Cake\Http\Response
     */
    protected function respondPage(array $items, int $total, int $page, int $perPage, array $meta = []): Response
    {
        return $this->respond($items, 200, ['pagination' => [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'total_pages' => (int)ceil($total / $perPage),
        ]] + $meta);
    }
}
