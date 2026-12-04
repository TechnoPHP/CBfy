<?php
declare(strict_types=1);

namespace App\Mailer;

use Cake\Mailer\Mailer;

/**
 * Storefront form notifications (Phase 06, P6-D2): a contact-form message sent to the store.
 * Templates: templates/email/{html,text}/form_contact_message.php, layout `auth` (plain).
 */
class FormMailer extends Mailer
{
    /**
     * @param string $to Store address.
     * @param string $storeName Store name.
     * @param array{name: string, email: string, phone: string|null, message: string} $message Message.
     * @param string $pageTitle Page the form was on.
     * @param string $adminLink Link to Forms → Messages.
     * @return void
     */
    public function contactMessage(
        string $to,
        string $storeName,
        array $message,
        string $pageTitle,
        string $adminLink,
    ): void {
        $this->setTo($to)
            // The visitor's address is validated (no line breaks) before it gets here.
            ->setReplyTo($message['email'], $message['name'])
            ->setSubject("New message from {$message['name']} ({$storeName})")
            ->setEmailFormat('both')
            ->viewBuilder()->setLayout('auth')->setTemplate('form_contact_message')
            ->setVars(compact('storeName', 'message', 'pageTitle', 'adminLink'));
    }
}
