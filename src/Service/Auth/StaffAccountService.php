<?php
declare(strict_types=1);

namespace App\Service\Auth;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Auth\AuthNotifier;
use App\Auth\EmailAddress;
use App\Auth\PasswordPolicy;
use App\Auth\Realm;
use App\Auth\RoleCatalog;
use App\Auth\Session\SessionStore;
use App\Auth\TokenPurpose;
use App\Auth\TokenService;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;
use SensitiveParameter;

/**
 * Store-admin accounts: invite, change role, disable/enable, resend invitation, accept
 * invitation, list. Used by the store's own admin API (Super Admin only) AND by the platform
 * super admin's signed API (decision P3-D5), so every rule lives here, once:
 *
 * - only actors that may manage staff (Super Admin role, platform, system) get past guard()
 * - nobody changes their own role or status
 * - only a Super Admin / the platform / system grants or removes the Super Admin role
 * - the store always keeps at least one non-disabled Super Admin
 * - role change and disable sign the target out everywhere
 */
final class StaffAccountService
{
    public const STATUSES = ['invited', 'active', 'disabled'];

    /**
     * @param \App\Auth\TokenService $tokens Tokens.
     * @param \App\Auth\Session\SessionStore $sessions Sessions.
     * @param \App\Auth\AuditLogger $audit Audit.
     * @param \App\Auth\AuthNotifier $notifier Mail.
     */
    public function __construct(
        private readonly TokenService $tokens,
        private readonly SessionStore $sessions,
        private readonly AuditLogger $audit,
        private readonly AuthNotifier $notifier,
    ) {
    }

    /**
     * @param array<string, mixed> $filters `status`, `role` (code), `q` (name/email contains).
     * @param int $page Page (1-based).
     * @param int $limit Page size (1-100).
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(array $filters, int $page, int $limit): array
    {
        $query = self::staff()->find()
            ->contain(['Roles'])
            ->orderBy(['StaffUsers.name' => 'ASC', 'StaffUsers.id' => 'ASC']);
        if (isset($filters['status']) && in_array($filters['status'], self::STATUSES, true)) {
            $query->where(['StaffUsers.status' => $filters['status']]);
        }
        if (isset($filters['role']) && is_string($filters['role']) && $filters['role'] !== '') {
            $query->where(['Roles.code' => $filters['role']]);
        }
        if (isset($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['q'])) . '%';
            $query->where(['OR' => ['StaffUsers.name LIKE' => $like, 'StaffUsers.email LIKE' => $like]]);
        }
        $total = $query->count();
        $rows = $query->limit($limit)->page($page)->all();
        $items = [];
        foreach ($rows as $row) {
            $items[] = self::present($row);
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param mixed $email Email.
     * @param mixed $name Name.
     * @param mixed $roleCode Role code.
     * @return array<string, mixed> The invited store admin.
     */
    public function invite(Actor $actor, mixed $email, mixed $name, mixed $roleCode): array
    {
        $this->guard($actor);
        $email = EmailAddress::normalize($email);
        $name = is_string($name) ? trim($name) : '';
        $errors = [];
        if (!EmailAddress::isValid($email)) {
            $errors['email'] = ['Enter a valid email address.'];
        }
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = ['Enter a name (up to 120 characters).'];
        }
        $role = is_string($roleCode) ? $this->roleByCode($roleCode) : null;
        if ($role === null) {
            $errors['role_code'] = ['Choose a role.'];
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        assert($role !== null);
        if ($role->get('code') === RoleCatalog::SUPER_ADMIN && !$actor->canGrantSuperAdmin()) {
            throw self::forbidden('Only a Super Admin can grant the Super Admin role.');
        }
        if (self::staff()->exists(['email' => $email])) {
            throw new ApiException(ErrorCode::CONFLICT, 'A store admin with this email address already exists.', 409);
        }

        $user = $this->create($email, $name, (int)$role->get('id'));
        $this->sendInvitation($user, $role->get('code') === RoleCatalog::SUPER_ADMIN && $actor->type === Actor::SYSTEM);
        $this->audit->record($actor, 'staff.invited', 'staff_user', $user->get('id'), ['role' => $role->get('code')]);

        return $this->find((string)$user->get('uuid'));
    }

    /**
     * The store owner's first account (setup API / CLI). Does nothing when the store already has
     * a Super Admin. Idempotent.
     *
     * @param mixed $email Email.
     * @param mixed $name Name.
     * @return array<string, mixed>|null The invited owner, or null when one already existed.
     */
    public function inviteOwner(mixed $email, mixed $name): ?array
    {
        $role = $this->roleByCode(RoleCatalog::SUPER_ADMIN);
        if ($role === null) {
            throw new ApiException(
                ErrorCode::SERVICE_UNAVAILABLE,
                'Roles are not set up yet. Run the tenant migrations.',
                503,
            );
        }
        if (self::staff()->exists(['role_id' => $role->get('id')])) {
            return null;
        }

        return $this->invite(Actor::system(), $email, $name, RoleCatalog::SUPER_ADMIN);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Target store admin.
     * @param array<string, mixed> $changes `role_code` and/or `status` (`active` / `disabled`).
     * @return array<string, mixed> Updated store admin.
     */
    public function update(Actor $actor, string $uuid, array $changes): array
    {
        $this->guard($actor);
        $target = $this->entity($uuid);
        if ($actor->staffUserId() === (int)$target->get('id')) {
            throw self::forbidden('You cannot change your own role or status.');
        }
        $roleCode = $changes['role_code'] ?? null;
        $status = $changes['status'] ?? null;
        if ($roleCode === null && $status === null) {
            throw ApiException::validation(['role_code' => ['Nothing to change.']]);
        }

        $currentRole = $this->roleById((int)$target->get('role_id'));
        $isSuperAdmin = $currentRole->get('code') === RoleCatalog::SUPER_ADMIN;
        $newRole = null;
        if ($roleCode !== null) {
            $newRole = is_string($roleCode) ? $this->roleByCode($roleCode) : null;
            if ($newRole === null) {
                throw ApiException::validation(['role_code' => ['Choose a role.']]);
            }
            $touchesSuperAdmin = $isSuperAdmin || $newRole->get('code') === RoleCatalog::SUPER_ADMIN;
            $changesRole = $newRole->get('id') !== $currentRole->get('id');
            if ($touchesSuperAdmin && $changesRole && !$actor->canGrantSuperAdmin()) {
                throw self::forbidden('Only a Super Admin can grant or remove the Super Admin role.');
            }
        }
        $newStatus = null;
        if ($status !== null) {
            if (!in_array($status, ['active', 'disabled'], true)) {
                throw ApiException::validation(['status' => ['Status must be active or disabled.']]);
            }
            // Enabling an account that never accepted its invitation puts it back to "invited".
            $newStatus = $status === 'active' && $target->get('password_hash') === null ? 'invited' : $status;
        }

        $losesSuperAdmin = $isSuperAdmin
            && (($newRole !== null && $newRole->get('code') !== RoleCatalog::SUPER_ADMIN) || $newStatus === 'disabled');
        if ($losesSuperAdmin && $this->otherSuperAdmins((int)$currentRole->get('id'), (int)$target->get('id')) === 0) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'The store must keep at least one Super Admin. Make someone else Super Admin first.',
                409,
            );
        }

        $fromRole = (string)$currentRole->get('code');
        $fromStatus = (string)$target->get('status');
        if ($newRole !== null) {
            $target->set('role_id', $newRole->get('id'));
        }
        if ($newStatus !== null) {
            $target->set('status', $newStatus);
        }
        self::staff()->saveOrFail($target);

        $id = (int)$target->get('id');
        if ($newRole !== null && $newRole->get('code') !== $fromRole) {
            $this->sessions->destroyAllFor(Realm::Staff, $id);
            $this->audit->record($actor, 'staff.role_changed', 'staff_user', $id, [
                'from' => $fromRole,
                'to' => $newRole->get('code'),
            ]);
        }
        if ($newStatus !== null && $newStatus !== $fromStatus) {
            if ($newStatus === 'disabled') {
                $this->sessions->destroyAllFor(Realm::Staff, $id);
            }
            $this->audit->record($actor, 'staff.status_changed', 'staff_user', $id, [
                'from' => $fromStatus,
                'to' => $newStatus,
            ]);
        }

        return $this->find($uuid);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Target.
     * @return array<string, mixed>
     */
    public function resendInvitation(Actor $actor, string $uuid): array
    {
        $this->guard($actor);
        $target = $this->entity($uuid);
        if ($target->get('status') !== 'invited') {
            throw new ApiException(ErrorCode::CONFLICT, 'Only pending invitations can be sent again.', 409);
        }
        $this->sendInvitation($target, false);
        $this->audit->record($actor, 'staff.invitation_resent', 'staff_user', $target->get('id'));

        return $this->find($uuid);
    }

    /**
     * @param mixed $token Raw invitation token.
     * @param mixed $password Chosen password.
     * @param mixed $name Optional new display name.
     * @param string|null $ip Client IP.
     * @return array<string, mixed> The now active store admin.
     */
    public function acceptInvitation(
        #[SensitiveParameter] mixed $token,
        #[SensitiveParameter] mixed $password,
        mixed $name,
        ?string $ip,
    ): array {
        $password = PasswordService::requirePassword($password, 'password');
        $user = $this->tokens->consume(
            Realm::Staff,
            is_string($token) ? $token : '',
            TokenPurpose::INVITATION,
            function (int $userId) use ($password, $name): EntityInterface {
                $user = self::staff()->get($userId);
                if ($user->get('status') !== 'invited') {
                    throw TokenService::invalidToken();
                }
                if (is_string($name) && trim($name) !== '') {
                    if (mb_strlen(trim($name)) > 120) {
                        throw ApiException::validation(['name' => ['Use up to 120 characters.']]);
                    }
                    $user->set('name', trim($name));
                }
                PasswordPolicy::assert($password, (string)$user->get('email'));
                $user->set('status', 'active');
                PasswordService::applyPassword(Realm::Staff, $user, $password);

                return $user;
            },
        );
        $this->audit->record(
            Actor::anonymous(Realm::Staff, $ip),
            'staff.invitation_accepted',
            'staff_user',
            $user->get('id'),
        );

        return $this->find((string)$user->get('uuid'));
    }

    /**
     * @param string $uuid Store admin uuid.
     * @return array<string, mixed>
     */
    public function find(string $uuid): array
    {
        $row = self::staff()->find()->contain(['Roles'])->where(['StaffUsers.uuid' => $uuid])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Store admin not found.', 404);
        }

        return self::present($row);
    }

    /**
     * Client-safe representation (never password data, tokens or lockout counters).
     *
     * @param \Cake\Datasource\EntityInterface $row Staff user with Roles.
     * @return array<string, mixed>
     */
    public static function present(EntityInterface $row): array
    {
        $role = $row->get('role');

        return [
            'uuid' => (string)$row->get('uuid'),
            'email' => (string)$row->get('email'),
            'name' => (string)$row->get('name'),
            'status' => (string)$row->get('status'),
            'role' => $role instanceof EntityInterface
                ? ['code' => (string)$role->get('code'), 'name' => (string)$role->get('name')]
                : null,
            'last_login_at' => $row->get('last_login_at')?->toIso8601String(),
            'created' => $row->get('created')?->toIso8601String(),
        ];
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @return void
     */
    private function guard(Actor $actor): void
    {
        if (!$actor->canManageStaff()) {
            throw self::forbidden('Only a Super Admin can manage store admins.');
        }
    }

    /**
     * @param string $email Email.
     * @param string $name Name.
     * @param int $roleId Role id.
     * @return \Cake\Datasource\EntityInterface
     */
    private function create(string $email, string $name, int $roleId): EntityInterface
    {
        $table = self::staff();
        $user = $table->newEntity([
            'uuid' => Text::uuid(),
            'email' => $email,
            'name' => $name,
            'password_hash' => null,
            'status' => 'invited',
            'role_id' => $roleId,
            'failed_logins' => 0,
        ], ['accessibleFields' => ['*' => true]]);

        return $table->saveOrFail($user);
    }

    /**
     * @param \Cake\Datasource\EntityInterface $user Invited user.
     * @param bool $owner Owner wording.
     * @return void
     */
    private function sendInvitation(EntityInterface $user, bool $owner): void
    {
        $token = $this->tokens->issue(Realm::Staff, (int)$user->get('id'), TokenPurpose::INVITATION);
        $this->notifier->staffInvitation((string)$user->get('email'), (string)$user->get('name'), $token, $owner);
    }

    /**
     * @param int $superAdminRoleId Role id.
     * @param int $excludeId Target id.
     * @return int Non-disabled Super Admins other than the target.
     */
    private function otherSuperAdmins(int $superAdminRoleId, int $excludeId): int
    {
        return self::staff()->find()
            ->where(['role_id' => $superAdminRoleId, 'status IN' => ['active', 'invited'], 'id !=' => $excludeId])
            ->count();
    }

    /**
     * @param string $uuid Uuid.
     * @return \Cake\Datasource\EntityInterface
     */
    private function entity(string $uuid): EntityInterface
    {
        $row = self::staff()->find()->where(['uuid' => $uuid])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Store admin not found.', 404);
        }

        return $row;
    }

    /**
     * @param string $code Code.
     * @return \Cake\Datasource\EntityInterface|null
     */
    private function roleByCode(string $code): ?EntityInterface
    {
        $role = TableRegistry::getTableLocator()->get('Roles')->find()->where(['code' => $code])->first();

        return $role instanceof EntityInterface ? $role : null;
    }

    /**
     * @param int $id Id.
     * @return \Cake\Datasource\EntityInterface
     */
    private function roleById(int $id): EntityInterface
    {
        return TableRegistry::getTableLocator()->get('Roles')->get($id);
    }

    /**
     * @param string $message Message.
     * @return \App\Error\ApiException
     */
    private static function forbidden(string $message): ApiException
    {
        return new ApiException(ErrorCode::FORBIDDEN, $message, 403);
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function staff(): Table
    {
        $table = TableRegistry::getTableLocator()->get('StaffUsers');

        return $table;
    }
}
