<?php
declare(strict_types=1);

namespace App\Cms\Forms;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * Forms → Messages and Forms → Subscribers in the store admin (Phase 06, P6-D2).
 * Personal data: every export and delete is audited (without the data itself).
 */
final class FormInboxService
{
    public const MESSAGE_STATUSES = ['new', 'read', 'archived'];

    public const SUBSCRIBER_STATUSES = ['subscribed', 'unsubscribed'];

    /**
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param int $page Page.
     * @param int $perPage Per page.
     * @param string|null $status new|read|archived ('' = new and read).
     * @param string|null $search Name, email or text.
     * @return array{0: list<array<string, mixed>>, 1: int, 2: int} [items, total, unread]
     */
    public function messages(int $page, int $perPage, ?string $status, ?string $search): array
    {
        $table = self::messagesTable();
        $query = $table->find()->orderBy(['created' => 'DESC', 'id' => 'DESC']);
        if ($status !== null && in_array($status, self::MESSAGE_STATUSES, true)) {
            $query->where(['status' => $status]);
        } else {
            $query->where(['status IN' => ['new', 'read']]);
        }
        $like = self::like($search);
        if ($like !== null) {
            $query->where(['OR' => ['name LIKE' => $like, 'email LIKE' => $like, 'message LIKE' => $like]]);
        }
        $total = $query->count();
        $pages = $this->pageTitles();
        $items = array_values(array_map(
            fn(EntityInterface $r): array => self::presentMessage($r, $pages, true),
            $query->limit($perPage)->page($page)->all()->toList(),
        ));

        return [$items, $total, $table->find()->where(['status' => 'new'])->count()];
    }

    /**
     * @param string $uuid Uuid.
     * @return array<string, mixed>
     */
    public function message(string $uuid): array
    {
        return self::presentMessage($this->messageRow($uuid), $this->pageTitles(), false);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Uuid.
     * @param mixed $status new|read|archived
     * @return array<string, mixed>
     */
    public function setMessageStatus(Actor $actor, string $uuid, mixed $status): array
    {
        if (!in_array($status, self::MESSAGE_STATUSES, true)) {
            throw ApiException::validation(['status' => ['Choose new, read or archived.']]);
        }
        $row = $this->messageRow($uuid);
        if ($row->get('status') !== $status) {
            $row->set('status', $status);
            self::messagesTable()->saveOrFail($row);
            $this->audit->record($actor, 'form_message.status_changed', 'contact_message', $uuid, [
                'status' => $status,
            ]);
        }

        return self::presentMessage($row, $this->pageTitles(), false);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Uuid.
     * @return void
     */
    public function deleteMessage(Actor $actor, string $uuid): void
    {
        $row = $this->messageRow($uuid);
        self::messagesTable()->deleteOrFail($row);
        $this->audit->record($actor, 'form_message.deleted', 'contact_message', $uuid);
    }

    /**
     * @param int $page Page.
     * @param int $perPage Per page.
     * @param string|null $status subscribed|unsubscribed
     * @param string|null $search Email or name.
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function subscribers(int $page, int $perPage, ?string $status, ?string $search): array
    {
        $query = $this->subscriberQuery($status, $search);
        $total = $query->count();
        $pages = $this->pageTitles();

        return [array_values(array_map(
            fn(EntityInterface $r): array => self::presentSubscriber($r, $pages),
            $query->limit($perPage)->page($page)->all()->toList(),
        )), $total];
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Uuid.
     * @param mixed $status subscribed|unsubscribed (only unsubscribing is possible from the admin).
     * @return array<string, mixed>
     */
    public function setSubscriberStatus(Actor $actor, string $uuid, mixed $status): array
    {
        if ($status !== 'unsubscribed') {
            throw ApiException::validation([
                'status' => [
                    'Only the person can subscribe again (with the newsletter form); you can unsubscribe them.',
                ],
            ]);
        }
        $row = $this->subscriberRow($uuid);
        if ($row->get('status') !== 'unsubscribed') {
            $row->patch(['status' => 'unsubscribed', 'unsubscribed_at' => DateTime::now()], ['guard' => false]);
            self::subscribersTable()->saveOrFail($row);
            $this->audit->record($actor, 'subscriber.unsubscribed', 'newsletter_subscriber', $uuid);
        }

        return self::presentSubscriber($row, $this->pageTitles());
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Uuid.
     * @return void
     */
    public function deleteSubscriber(Actor $actor, string $uuid): void
    {
        $row = $this->subscriberRow($uuid);
        self::subscribersTable()->deleteOrFail($row);
        $this->audit->record($actor, 'subscriber.deleted', 'newsletter_subscriber', $uuid);
    }

    /**
     * CSV of subscribers (UTF-8 with BOM, so spreadsheet programs read accents correctly).
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param string|null $status Filter.
     * @return string
     */
    public function exportSubscribers(Actor $actor, ?string $status): string
    {
        $query = $this->subscriberQuery($status, null);
        $out = fopen('php://temp', 'r+');
        assert($out !== false);
        fwrite($out, "\xEF\xBB\xBF");
        $header = ['email', 'name', 'status', 'consented_at', 'consent_text', 'unsubscribed_at', 'created'];
        fputcsv($out, $header, ',', '"', '');
        $count = 0;
        foreach ($query->all() as $row) {
            fputcsv($out, array_map([self::class, 'csvCell'], [
                (string)$row->get('email'),
                (string)($row->get('name') ?? ''),
                (string)$row->get('status'),
                (string)$row->get('consented_at')?->toIso8601String(),
                (string)$row->get('consent_text'),
                (string)$row->get('unsubscribed_at')?->toIso8601String(),
                (string)$row->get('created')?->toIso8601String(),
            ]), ',', '"', '');
            $count++;
        }
        rewind($out);
        $csv = (string)stream_get_contents($out);
        fclose($out);
        $this->audit->record($actor, 'subscribers.exported', 'newsletter_subscriber', 'export', [
            'rows' => $count,
            'status' => $status,
        ]);

        return $csv;
    }

    /**
     * Unread message count (admin navigation badge).
     *
     * @return int
     */
    public function unreadCount(): int
    {
        return self::messagesTable()->find()->where(['status' => 'new'])->count();
    }

    /**
     * A cell a spreadsheet won't run as a formula (CSV injection).
     *
     * @param string $value Value.
     * @return string
     */
    public static function csvCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }

    /**
     * @param string|null $status Status.
     * @param string|null $search Search.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface>
     */
    private function subscriberQuery(?string $status, ?string $search): mixed
    {
        $query = self::subscribersTable()->find()->orderBy(['created' => 'DESC', 'id' => 'DESC']);
        if ($status !== null && in_array($status, self::SUBSCRIBER_STATUSES, true)) {
            $query->where(['status' => $status]);
        }
        $like = self::like($search);
        if ($like !== null) {
            $query->where(['OR' => ['email LIKE' => $like, 'name LIKE' => $like]]);
        }

        return $query;
    }

    /**
     * @param string|null $search Search.
     * @return string|null
     */
    private static function like(?string $search): ?string
    {
        $search = trim((string)$search);
        if ($search === '') {
            return null;
        }

        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($search, 0, 100)) . '%';
    }

    /**
     * @return array<int, string>
     */
    private function pageTitles(): array
    {
        return array_map('strval', TableRegistry::getTableLocator()->get('Pages')
            ->find('list', keyField: 'id', valueField: 'title')->toArray());
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Row.
     * @param array<int, string> $pages Page titles.
     * @param bool $excerpt Shorten the message.
     * @return array<string, mixed>
     */
    private static function presentMessage(EntityInterface $row, array $pages, bool $excerpt): array
    {
        $message = (string)$row->get('message');

        return [
            'uuid' => (string)$row->get('uuid'),
            'name' => (string)$row->get('name'),
            'email' => (string)$row->get('email'),
            'phone' => $row->get('phone'),
            'message' => $excerpt && mb_strlen($message) > 160 ? mb_substr($message, 0, 160) . '…' : $message,
            'status' => (string)$row->get('status'),
            'page_title' => $pages[(int)$row->get('page_id')] ?? null,
            'created' => $row->get('created')?->toIso8601String(),
        ];
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Row.
     * @param array<int, string> $pages Page titles.
     * @return array<string, mixed>
     */
    private static function presentSubscriber(EntityInterface $row, array $pages): array
    {
        return [
            'uuid' => (string)$row->get('uuid'),
            'email' => (string)$row->get('email'),
            'name' => $row->get('name'),
            'status' => (string)$row->get('status'),
            'consent_text' => (string)$row->get('consent_text'),
            'consented_at' => $row->get('consented_at')?->toIso8601String(),
            'unsubscribed_at' => $row->get('unsubscribed_at')?->toIso8601String(),
            'source_page_title' => $pages[(int)$row->get('source_page_id')] ?? null,
            'created' => $row->get('created')?->toIso8601String(),
        ];
    }

    /**
     * @param string $uuid Uuid.
     * @return \Cake\Datasource\EntityInterface
     */
    private function messageRow(string $uuid): EntityInterface
    {
        $row = preg_match('/^[0-9a-f-]{36}$/', $uuid)
            ? self::messagesTable()->find()->where(['uuid' => $uuid])->first()
            : null;
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Message not found.', 404);
        }

        return $row;
    }

    /**
     * @param string $uuid Uuid.
     * @return \Cake\Datasource\EntityInterface
     */
    private function subscriberRow(string $uuid): EntityInterface
    {
        $row = preg_match('/^[0-9a-f-]{36}$/', $uuid)
            ? self::subscribersTable()->find()->where(['uuid' => $uuid])->first()
            : null;
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Subscriber not found.', 404);
        }

        return $row;
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function messagesTable(): Table
    {
        return TableRegistry::getTableLocator()->get('ContactMessages');
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function subscribersTable(): Table
    {
        return TableRegistry::getTableLocator()->get('NewsletterSubscribers');
    }
}
