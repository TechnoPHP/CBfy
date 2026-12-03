<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Auth\AuditLogger;
use App\Auth\Authenticator\TenantSessionAuthenticator;
use App\Auth\IdentityLoader;
use App\Auth\Realm;
use App\Auth\Session\SessionStore;
use App\Controller\Api\V1\AuthenticatedApiController;
use App\Service\Auth\LoginService;
use App\Service\Auth\PasswordService;
use App\Service\Auth\StaffAccountService;
use Authentication\AuthenticationServiceInterface;
use Cake\Http\Response;

/**
 * Store-admin (staff) authentication: /api/v1/admin/auth/* (store hosts only).
 * Uses ONLY the staff realm: STAFFSESSID cookie, staff_sessions, staff tokens (P3-D6).
 */
class AuthController extends AuthenticatedApiController
{
    /**
     * POST /auth/login {email, password}
     *
     * @param \App\Service\Auth\LoginService $login Login.
     * @param \App\Auth\Session\SessionStore $sessions Sessions.
     * @param \App\Auth\IdentityLoader $identities Identities.
     * @return \Cake\Http\Response
     */
    public function login(LoginService $login, SessionStore $sessions, IdentityLoader $identities): Response
    {
        $this->request->allowMethod(['post']);
        $user = $login->login(Realm::Staff, $this->input('email'), $this->input('password'), $this->clientIp());

        // New session id on every login (no fixation); drop the browser's previous one.
        $previous = TenantSessionAuthenticator::cookieValue($this->request, Realm::Staff);
        if ($previous !== null) {
            $sessions->destroy(Realm::Staff, $previous);
        }
        $raw = $sessions->start(
            Realm::Staff,
            (int)$user->get('id'),
            $this->clientIp(),
            $this->request->getHeaderLine('User-Agent'),
        );
        $identity = $identities->load(Realm::Staff, (int)$user->get('id')) ?? [];

        return $this->respond(['user' => self::publicIdentity($identity)])
            ->withCookie(SessionStore::cookie(Realm::Staff, $raw));
    }

    /**
     * POST /auth/logout
     *
     * @param \App\Auth\AuditLogger $audit Audit.
     * @return \Cake\Http\Response
     */
    public function logout(AuditLogger $audit): Response
    {
        $this->request->allowMethod(['post']);
        $actor = $this->staffActor();
        $service = $this->request->getAttribute('authentication');
        $response = $this->respond(['signed_out' => true]);
        if ($service instanceof AuthenticationServiceInterface) {
            $result = $service->clearIdentity($this->request, $response);
            $response = $result['response'];
            assert($response instanceof Response);
        }
        $audit->record($actor, 'staff.logout', 'staff_user', $actor->staffUserId());

        return $response;
    }

    /**
     * GET /auth/me: the signed-in store admin with role and permissions.
     *
     * @return \Cake\Http\Response
     */
    public function me(): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond(['user' => self::publicIdentity($this->requireIdentityData())]);
    }

    /**
     * POST /auth/password/forgot {email} -> always 202.
     *
     * @param \App\Service\Auth\PasswordService $passwords Passwords.
     * @return \Cake\Http\Response
     */
    public function forgotPassword(PasswordService $passwords): Response
    {
        $this->request->allowMethod(['post']);
        $passwords->forgot(Realm::Staff, $this->input('email'), $this->clientIp());

        return $this->respond(
            ['message' => 'If an account exists for this email, we have sent a link to reset the password.'],
            202,
        );
    }

    /**
     * POST /auth/password/reset {token, password}
     *
     * @param \App\Service\Auth\PasswordService $passwords Passwords.
     * @return \Cake\Http\Response
     */
    public function resetPassword(PasswordService $passwords): Response
    {
        $this->request->allowMethod(['post']);
        $passwords->reset(Realm::Staff, $this->input('token'), $this->input('password'), $this->clientIp());

        return $this->respond(['message' => 'Your password has been changed. You can sign in now.']);
    }

    /**
     * POST /auth/invitation/accept {token, password, name?}
     *
     * @param \App\Service\Auth\StaffAccountService $staff Staff.
     * @return \Cake\Http\Response
     */
    public function acceptInvitation(StaffAccountService $staff): Response
    {
        $this->request->allowMethod(['post']);
        $user = $staff->acceptInvitation(
            $this->input('token'),
            $this->input('password'),
            $this->input('name'),
            $this->clientIp(),
        );

        return $this->respond(['user' => $user, 'message' => 'Your account is ready. You can sign in now.']);
    }

    /**
     * POST /auth/password/change {current_password, password}
     *
     * @param \App\Service\Auth\PasswordService $passwords Passwords.
     * @return \Cake\Http\Response
     */
    public function changePassword(PasswordService $passwords): Response
    {
        $this->request->allowMethod(['post']);
        $identity = $this->requireIdentityData();
        $actor = $this->staffActor();
        $passwords->change(
            Realm::Staff,
            (int)$identity['id'],
            $this->input('current_password'),
            $this->input('password'),
            is_array($identity['session'] ?? null) ? (string)$identity['session']['id'] : null,
            $actor,
        );

        return $this->respond(['message' => 'Your password has been changed. Other devices were signed out.']);
    }
}
