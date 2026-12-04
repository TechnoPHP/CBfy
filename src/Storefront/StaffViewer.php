<?php
declare(strict_types=1);

namespace App\Storefront;

use App\Auth\Authenticator\TenantSessionAuthenticator;
use App\Auth\IdentityLoader;
use App\Auth\Realm;
use App\Auth\Session\SessionStore;
use Cake\Http\ServerRequest;

/**
 * Recognises a signed-in store admin on storefront pages (Phase 05), for previews and the
 * maintenance-mode bypass. Read-only: it never starts, extends or changes a session, and the
 * storefront shows nothing more than the live store unless the admin's role allows it.
 */
class StaffViewer
{
    /**
     * @param \App\Auth\Session\SessionStore $sessions Sessions.
     * @param \App\Auth\IdentityLoader $identities Identities.
     */
    public function __construct(
        private readonly SessionStore $sessions,
        private readonly IdentityLoader $identities,
    ) {
    }

    /**
     * @param \Cake\Http\ServerRequest $request Request.
     * @return array<string, mixed>|null The admin's identity (with permissions), or null.
     */
    public function identify(ServerRequest $request): ?array
    {
        $raw = TenantSessionAuthenticator::cookieValue($request, Realm::Staff);
        if ($raw === null) {
            return null;
        }
        $session = $this->sessions->find(Realm::Staff, $raw);

        return $session === null ? null : $this->identities->load(Realm::Staff, $session['user_id']);
    }

    /**
     * @param array<string, mixed>|null $identity Identity.
     * @param string $permission Permission.
     * @return bool
     */
    public static function can(?array $identity, string $permission): bool
    {
        return $identity !== null && in_array($permission, (array)($identity['permissions'] ?? []), true);
    }
}
