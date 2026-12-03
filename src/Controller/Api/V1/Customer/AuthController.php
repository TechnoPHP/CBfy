<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Customer;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Auth\Authenticator\TenantSessionAuthenticator;
use App\Auth\IdentityLoader;
use App\Auth\Realm;
use App\Auth\Session\SessionStore;
use App\Controller\Api\V1\AuthenticatedApiController;
use App\Service\Auth\CustomerAccountService;
use App\Service\Auth\LoginService;
use App\Service\Auth\PasswordService;
use Authentication\AuthenticationServiceInterface;
use Cake\Http\Response;

/**
 * Customer authentication: /api/v1/customer/auth/* (store hosts only; APIs only in Phase 03,
 * decision P3-D4). Uses ONLY the customer realm: CUSTSESSID cookie, customer_sessions, customer
 * tokens, customer rate-limit buckets (decision P3-D6).
 */
class AuthController extends AuthenticatedApiController
{
    /**
     * POST /auth/register {email, password, first_name, last_name?} -> 202 (verification email).
     *
     * @param \App\Service\Auth\CustomerAccountService $customers Customers.
     * @return \Cake\Http\Response
     */
    public function register(CustomerAccountService $customers): Response
    {
        $this->request->allowMethod(['post']);
        $customers->register((array)$this->request->getData(), $this->clientIp());

        return $this->respond(
            ['message' => 'Check your inbox: we have sent a link to confirm your email address.'],
            202,
        );
    }

    /**
     * POST /auth/verify-email {token}
     *
     * @param \App\Service\Auth\CustomerAccountService $customers Customers.
     * @return \Cake\Http\Response
     */
    public function verifyEmail(CustomerAccountService $customers): Response
    {
        $this->request->allowMethod(['post']);
        $customers->verifyEmail($this->input('token'), $this->clientIp());

        return $this->respond(['message' => 'Your email address is confirmed. You can sign in now.']);
    }

    /**
     * POST /auth/resend-verification {email} -> always 202.
     *
     * @param \App\Service\Auth\CustomerAccountService $customers Customers.
     * @return \Cake\Http\Response
     */
    public function resendVerification(CustomerAccountService $customers): Response
    {
        $this->request->allowMethod(['post']);
        $customers->resendVerification($this->input('email'), $this->clientIp());

        return $this->respond(
            ['message' => 'If this email is waiting for confirmation, we have sent the link again.'],
            202,
        );
    }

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
        $user = $login->login(Realm::Customer, $this->input('email'), $this->input('password'), $this->clientIp());
        $previous = TenantSessionAuthenticator::cookieValue($this->request, Realm::Customer);
        if ($previous !== null) {
            $sessions->destroy(Realm::Customer, $previous);
        }
        $raw = $sessions->start(
            Realm::Customer,
            (int)$user->get('id'),
            $this->clientIp(),
            $this->request->getHeaderLine('User-Agent'),
        );
        $identity = $identities->load(Realm::Customer, (int)$user->get('id')) ?? [];

        return $this->respond(['customer' => self::publicIdentity($identity)])
            ->withCookie(SessionStore::cookie(Realm::Customer, $raw));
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
        $identity = $this->requireIdentityData();
        $response = $this->respond(['signed_out' => true]);
        $service = $this->request->getAttribute('authentication');
        if ($service instanceof AuthenticationServiceInterface) {
            $response = $service->clearIdentity($this->request, $response)['response'];
            assert($response instanceof Response);
        }
        $id = (int)$identity['id'];
        $audit->record(Actor::customer($id, $this->clientIp()), 'customer.logout', 'customer', $id);

        return $response;
    }

    /**
     * GET /auth/me
     *
     * @return \Cake\Http\Response
     */
    public function me(): Response
    {
        $this->request->allowMethod(['get']);

        return $this->respond(['customer' => self::publicIdentity($this->requireIdentityData())]);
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
        $passwords->forgot(Realm::Customer, $this->input('email'), $this->clientIp());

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
        $passwords->reset(Realm::Customer, $this->input('token'), $this->input('password'), $this->clientIp());

        return $this->respond(['message' => 'Your password has been changed. You can sign in now.']);
    }
}
