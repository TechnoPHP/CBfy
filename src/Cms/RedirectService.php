<?php
declare(strict_types=1);

namespace App\Cms;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Storefront\Design\LayoutSettingsValidator;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * Storefront URL redirects (Phase 06, P6-D8).
 *
 * - Automatic: when a published page changes its address, /pages/<old> → /pages/<new> (301).
 *   Existing redirects that pointed to the old address are moved to the new one, so there are
 *   never chains.
 * - Manual (Pages → Redirects): from a store path to a store path or an https address, 301 or 302.
 *   Loops and chains are refused.
 * - The storefront checks redirects only for paths nothing else answers (before its 404 page).
 */
final class RedirectService
{
    public const CODES = [301, 302];

    private const RESERVED = ['/admin', '/api', '/__design', '/__pages', '/forms', '/build'];

    /**
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @param int $page Page.
     * @param int $perPage Per page.
     * @param string|null $search Search in either path.
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function list(int $page, int $perPage, ?string $search = null): array
    {
        $query = self::table()->find()->orderBy(['from_path' => 'ASC']);
        $search = trim((string)$search);
        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($search, 0, 100)) . '%';
            $query->where(['OR' => ['from_path LIKE' => $like, 'to_path LIKE' => $like]]);
        }
        $total = $query->count();

        $rows = $query->limit($perPage)->page($page)->all()->toList();

        return [array_values(array_map([self::class, 'present'], $rows)), $total];
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param array<string, mixed> $data from_path, to_path, status_code
     * @return array<string, mixed>
     */
    public function create(Actor $actor, array $data): array
    {
        [$from, $to, $code] = $this->validate($data, null);
        $table = self::table();
        $row = $table->saveOrFail($table->newEntity([
            'from_path' => $from,
            'to_path' => $to,
            'status_code' => $code,
            'source' => 'manual',
            'created_by' => $actor->staffUserId(),
        ], ['accessibleFields' => ['*' => true]]));
        $this->audit->record($actor, 'redirect.created', 'redirect', (int)$row->get('id'), [
            'from' => $from,
            'to' => $to,
        ]);

        return self::present($row);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param int $id Id.
     * @param array<string, mixed> $data Changes.
     * @return array<string, mixed>
     */
    public function update(Actor $actor, int $id, array $data): array
    {
        $row = $this->row($id);
        [$from, $to, $code] = $this->validate($data + [
            'from_path' => $row->get('from_path'),
            'to_path' => $row->get('to_path'),
            'status_code' => (int)$row->get('status_code'),
        ], $id);
        $row->patch(['from_path' => $from, 'to_path' => $to, 'status_code' => $code], ['guard' => false]);
        self::table()->saveOrFail($row);
        $this->audit->record($actor, 'redirect.updated', 'redirect', $id, ['from' => $from, 'to' => $to]);

        return self::present($row);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param int $id Id.
     * @return void
     */
    public function delete(Actor $actor, int $id): void
    {
        $row = $this->row($id);
        self::table()->deleteOrFail($row);
        $this->audit->record($actor, 'redirect.deleted', 'redirect', $id, ['from' => $row->get('from_path')]);
    }

    /**
     * The redirect for a request path, if any.
     *
     * @param string $path Request path.
     * @return array{to: string, code: int}|null
     */
    public function match(string $path): ?array
    {
        $path = self::normalise($path);
        if ($path === null) {
            return null;
        }
        $row = self::table()->find()->where(['from_path' => $path])->first();

        return $row instanceof EntityInterface
            ? ['to' => (string)$row->get('to_path'), 'code' => (int)$row->get('status_code')]
            : null;
    }

    /**
     * Automatic redirect after a published page moved (no chains: redirects to the old address
     * move to the new one; a redirect away from the new address is removed, the page answers there).
     *
     * @param int $pageId Page id.
     * @param string $from Old path.
     * @param string $to New path.
     * @return void
     */
    public function pageMoved(int $pageId, string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }
        $table = self::table();
        $table->updateAll(['to_path' => $to], ['to_path' => $from]);
        $table->deleteAll(['from_path' => $to]);
        $table->deleteAll(['from_path' => $from]);
        $table->deleteAll(['from_path = to_path']);
        $table->saveOrFail($table->newEntity([
            'from_path' => $from,
            'to_path' => $to,
            'status_code' => 301,
            'source' => 'auto',
            'page_id' => $pageId,
        ], ['accessibleFields' => ['*' => true]]));
    }

    /**
     * A page now answers at this path: a redirect away from it would hide the page.
     *
     * @param string $path Path.
     * @return void
     */
    public function pathTaken(string $path): void
    {
        self::table()->deleteAll(['from_path' => $path]);
    }

    /**
     * A store path or https address a visitor can be sent to (archive "redirect" target too).
     *
     * @param mixed $to Value.
     * @return string|null Normalised target, or null when invalid.
     */
    public static function validTarget(mixed $to): ?string
    {
        if (!is_string($to)) {
            return null;
        }
        $to = trim($to);
        if ($to === '' || !LayoutSettingsValidator::validUrl($to)) {
            return null;
        }

        return $to;
    }

    /**
     * @param array<string, mixed> $data Data.
     * @param int|null $id Redirect being changed.
     * @return array{0: string, 1: string, 2: int}
     */
    private function validate(array $data, ?int $id): array
    {
        $errors = [];
        $from = self::normalise($data['from_path'] ?? null);
        if ($from === null || $from === '/') {
            $errors['from_path'] = ['Use a path on this store starting with /, such as /old-page.'];
        } elseif (self::reserved($from)) {
            $errors['from_path'] = ['This path belongs to the store system and can\'t be redirected.'];
        }
        $to = self::validTarget($data['to_path'] ?? null);
        if ($to === null) {
            $errors['to_path'] = ['Use a path on this store starting with / or an address starting with https://.'];
        }
        $code = $data['status_code'] ?? 301;
        if (!in_array($code, self::CODES, true)) {
            $errors['status_code'] = ['Choose 301 (permanent) or 302 (temporary).'];
        }
        if ($errors === [] && $from !== null && $to !== null) {
            $toPath = str_starts_with($to, '/') ? (string)strtok($to, '?#') : null;
            if ($toPath === $from) {
                $errors['to_path'] = ['A redirect can\'t point to itself.'];
            } else {
                $exists = self::table()->find()->where(['from_path' => $from] + ($id ? ['id !=' => $id] : []))->count();
                if ($exists > 0) {
                    $errors['from_path'] = ['There is already a redirect from this path.'];
                }
                if ($toPath !== null && $this->match($toPath) !== null) {
                    $errors['to_path'] = ['That path redirects somewhere else. Point directly to the final address.'];
                }
                $into = self::table()->find()->where(['to_path' => $from] + ($id ? ['id !=' => $id] : []))->count();
                if ($into > 0) {
                    $errors['from_path'] = [
                        'Other redirects point to this path. Change them first, so there is no chain.',
                    ];
                }
            }
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }

        /** @var array{0: string, 1: string, 2: int} */
        return [$from, $to, $code];
    }

    /**
     * @param mixed $path Path.
     * @return string|null
     */
    public static function normalise(mixed $path): ?string
    {
        if (!is_string($path)) {
            return null;
        }
        $path = trim($path);
        if (strlen($path) > 255 || !preg_match('@^/[A-Za-z0-9\-._~/%]*$@', $path) || str_contains($path, '//')) {
            return null;
        }

        return strlen($path) > 1 ? rtrim($path, '/') : $path;
    }

    /**
     * @param string $path Path.
     * @return bool
     */
    private static function reserved(string $path): bool
    {
        foreach (self::RESERVED as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param int $id Id.
     * @return \Cake\Datasource\EntityInterface
     */
    private function row(int $id): EntityInterface
    {
        $row = self::table()->find()->where(['id' => $id])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Redirect not found.', 404);
        }

        return $row;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Row.
     * @return array<string, mixed>
     */
    private static function present(EntityInterface $row): array
    {
        return [
            'id' => (int)$row->get('id'),
            'from_path' => (string)$row->get('from_path'),
            'to_path' => (string)$row->get('to_path'),
            'status_code' => (int)$row->get('status_code'),
            'source' => (string)$row->get('source'),
            'modified' => $row->get('modified')?->toIso8601String(),
        ];
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function table(): Table
    {
        return TableRegistry::getTableLocator()->get('Redirects');
    }
}
