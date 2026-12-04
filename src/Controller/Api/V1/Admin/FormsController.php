<?php
declare(strict_types=1);

namespace App\Controller\Api\V1\Admin;

use App\Cms\Forms\FormInboxService;
use App\Controller\Api\V1\AuthenticatedApiController;
use Cake\Http\Response;

/**
 * Storefront form submissions: /api/v1/admin/forms/... (Phase 06, P6-D2). forms.view / forms.manage.
 */
class FormsController extends AuthenticatedApiController
{
    /**
     * GET /forms/messages?status=&search=
     *
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function messages(FormInboxService $inbox): Response
    {
        [$page, $perPage] = $this->paging();
        [$status, $search] = $this->filters();
        [$items, $total, $unread] = $inbox->messages($page, $perPage, $status, $search);

        return $this->respondPage($items, $total, $page, $perPage, ['unread' => $unread]);
    }

    /**
     * GET /forms/messages/{uuid}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function message(string $uuid, FormInboxService $inbox): Response
    {
        return $this->respond($inbox->message($uuid));
    }

    /**
     * PATCH /forms/messages/{uuid} {status}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function editMessage(string $uuid, FormInboxService $inbox): Response
    {
        return $this->respond($inbox->setMessageStatus($this->staffActor(), $uuid, $this->input('status')));
    }

    /**
     * DELETE /forms/messages/{uuid}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function deleteMessage(string $uuid, FormInboxService $inbox): Response
    {
        $inbox->deleteMessage($this->staffActor(), $uuid);

        return $this->respond(['deleted' => true]);
    }

    /**
     * GET /forms/subscribers?status=&search=
     *
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function subscribers(FormInboxService $inbox): Response
    {
        [$page, $perPage] = $this->paging();
        [$status, $search] = $this->filters();
        [$items, $total] = $inbox->subscribers($page, $perPage, $status, $search);

        return $this->respondPage($items, $total, $page, $perPage);
    }

    /**
     * PATCH /forms/subscribers/{uuid} {status: unsubscribed}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function editSubscriber(string $uuid, FormInboxService $inbox): Response
    {
        return $this->respond($inbox->setSubscriberStatus($this->staffActor(), $uuid, $this->input('status')));
    }

    /**
     * DELETE /forms/subscribers/{uuid}
     *
     * @param string $uuid Uuid.
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function deleteSubscriber(string $uuid, FormInboxService $inbox): Response
    {
        $inbox->deleteSubscriber($this->staffActor(), $uuid);

        return $this->respond(['deleted' => true]);
    }

    /**
     * GET /forms/subscribers/export?status=: CSV download (audited).
     *
     * @param \App\Cms\Forms\FormInboxService $inbox Inbox.
     * @return \Cake\Http\Response
     */
    public function export(FormInboxService $inbox): Response
    {
        [$status] = $this->filters();
        $csv = $inbox->exportSubscribers($this->staffActor(), $status);

        return $this->response = $this->response
            ->withType('csv')
            ->withCharset('UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="subscribers-' . date('Y-m-d') . '.csv"')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withStringBody($csv);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function filters(): array
    {
        $status = $this->request->getQuery('status');
        $search = $this->request->getQuery('search');

        return [is_string($status) && $status !== '' ? $status : null, is_string($search) ? $search : null];
    }
}
