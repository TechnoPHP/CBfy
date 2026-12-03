<?php
declare(strict_types=1);

namespace App\Policy;

use App\Auth\Permission;
use Authorization\IdentityInterface;
use Authorization\Policy\RequestPolicyInterface;
use Authorization\Policy\Result;
use Authorization\Policy\ResultInterface;
use Cake\Http\ServerRequest;

/**
 * Request-level authorization for /api/v1/admin (cakephp/authorization).
 *
 * Every admin route declares the permission it needs in its route defaults (`_permission`):
 * a permission code, Permission::AUTHENTICATED (any signed-in store admin) or
 * Permission::PUBLIC. Deny by default: a route without `_permission` is refused (and a test
 * fails if any admin route lacks it).
 *
 * The UI hides what a user may not do, but this check is what counts.
 */
class RequestPolicy implements RequestPolicyInterface
{
    /**
     * @param \Authorization\IdentityInterface|null $identity Identity.
     * @param \Cake\Http\ServerRequest $request Request.
     * @return \Authorization\Policy\ResultInterface
     */
    public function canAccess(?IdentityInterface $identity, ServerRequest $request): ResultInterface
    {
        $required = $request->getParam('_permission');
        if (!is_string($required) || $required === '') {
            return new Result(false, 'route has no _permission');
        }
        if ($required === Permission::PUBLIC) {
            return new Result(true);
        }
        if ($identity === null) {
            return new Result(false, 'not signed in');
        }
        if ($required === Permission::AUTHENTICATED) {
            return new Result(true);
        }
        $permissions = $identity->getOriginalData()['permissions'] ?? [];

        return new Result(is_array($permissions) && in_array($required, $permissions, true), 'missing ' . $required);
    }
}
