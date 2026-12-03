<?php
declare(strict_types=1);

namespace App\Mailer;

use Cake\Mailer\Mailer;

/**
 * Authentication emails (Phase 03): staff invitation, password reset, email verification and
 * "your password was changed". Templates: templates/email/{html,text}/auth_*.php, layout `auth`.
 *
 * Links carry the token in the URL FRAGMENT (#token=...), so it never reaches server or proxy
 * access logs or the Referer header. Sending goes through App\Auth\AuthNotifier, which builds
 * the links and never lets a mail failure break the request.
 */
class AuthMailer extends Mailer
{
    /**
     * @param string $email To.
     * @param string $name Name.
     * @param string $storeName Store name.
     * @param string $link Accept link.
     * @param int $hours Link lifetime in hours.
     * @param bool $owner True for the store owner's first invitation.
     * @return void
     */
    public function staffInvitation(
        string $email,
        string $name,
        string $storeName,
        string $link,
        int $hours,
        bool $owner,
    ): void {
        $this->prepare($email, $name, $owner
            ? "Set up your {$storeName} store admin account"
            : "You have been invited to administer {$storeName}")
            ->viewBuilder()->setTemplate('auth_staff_invitation')
            ->setVars(compact('name', 'storeName', 'link', 'hours', 'owner'));
    }

    /**
     * @param string $email To.
     * @param string $name Name.
     * @param string $storeName Store name.
     * @param string $link Reset link.
     * @param int $minutes Link lifetime in minutes.
     * @return void
     */
    public function passwordReset(string $email, string $name, string $storeName, string $link, int $minutes): void
    {
        $this->prepare($email, $name, "Reset your {$storeName} password")
            ->viewBuilder()->setTemplate('auth_password_reset')
            ->setVars(compact('name', 'storeName', 'link', 'minutes'));
    }

    /**
     * @param string $email To.
     * @param string $name Name.
     * @param string $storeName Store name.
     * @param string $link Verification link.
     * @param int $hours Link lifetime in hours.
     * @return void
     */
    public function emailVerification(string $email, string $name, string $storeName, string $link, int $hours): void
    {
        $this->prepare($email, $name, "Confirm your email address for {$storeName}")
            ->viewBuilder()->setTemplate('auth_email_verification')
            ->setVars(compact('name', 'storeName', 'link', 'hours'));
    }

    /**
     * @param string $email To.
     * @param string $name Name.
     * @param string $storeName Store name.
     * @return void
     */
    public function passwordChanged(string $email, string $name, string $storeName): void
    {
        $this->prepare($email, $name, "Your {$storeName} password was changed")
            ->viewBuilder()->setTemplate('auth_password_changed')
            ->setVars(compact('name', 'storeName'));
    }

    /**
     * @param string $email To.
     * @param string $name Name.
     * @param string $subject Subject.
     * @return $this
     */
    private function prepare(string $email, string $name, string $subject)
    {
        $this->setTo($email, $name)
            ->setSubject($subject)
            ->setEmailFormat('both')
            ->viewBuilder()->setLayout('auth');

        return $this;
    }
}
