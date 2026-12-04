<?php
declare(strict_types=1);

namespace App\Storefront\Design;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;

/**
 * The store's own custom themes (Phase 05, decision P5-D6): color combinations a store admin
 * saved from a platform theme or from the draft's colors.
 *
 * Published versions keep a snapshot of the colors, so editing or deleting a custom theme never
 * changes the live storefront. The draft is updated with the theme when it uses it.
 */
final class StoreThemeService
{
    public const MAX_THEMES = 50;

    /**
     * @param \App\Storefront\Design\DesignCatalog $catalog Catalog.
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(
        private readonly DesignCatalog $catalog,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $out = [];
        foreach (self::table()->find()->orderBy(['name' => 'ASC'])->all() as $row) {
            $out[] = self::present($row);
        }

        return $out;
    }

    /**
     * @param string $uuid Uuid.
     * @return array<string, mixed>|null
     */
    public function find(string $uuid): ?array
    {
        $row = self::table()->find()->where(['uuid' => $uuid])->first();

        return $row instanceof EntityInterface ? self::present($row) : null;
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param mixed $name Name.
     * @param mixed $baseTheme Platform theme code it is based on.
     * @param mixed $tokens Full or partial tokens (missing ones come from the base theme).
     * @return array<string, mixed>
     */
    public function create(Actor $actor, mixed $name, mixed $baseTheme, mixed $tokens): array
    {
        $errors = [];
        $name = self::validName($name, null, $errors);
        $base = is_string($baseTheme) ? $this->catalog->theme($baseTheme) : null;
        if ($base === null) {
            $errors['base_theme'] = ['Choose a platform theme to start from.'];
        }
        $tokens ??= [];
        $tokenErrors = ThemeTokens::validate($tokens, false);
        foreach ($tokenErrors as $token => $messages) {
            $errors["tokens.{$token}"] = $messages;
        }
        if ($errors === [] && self::table()->find()->count() >= self::MAX_THEMES) {
            $errors['name'] = ['A store can keep at most ' . self::MAX_THEMES . ' custom themes. Delete one first.'];
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        assert($base instanceof ThemeDefinition && is_array($tokens));
        $resolved = ThemeTokens::resolve(array_merge($base->tokens, $tokens));
        $table = self::table();
        $row = $table->saveOrFail($table->newEntity([
            'uuid' => Text::uuid(),
            'name' => $name,
            'base_theme_code' => $base->code,
            'tokens' => $resolved,
            'created_by' => $actor->staffUserId(),
        ], ['accessibleFields' => ['*' => true]]));
        $this->audit->record($actor, 'design.theme_created', 'store_theme', (string)$row->get('uuid'), [
            'name' => $name,
            'base_theme' => $base->code,
        ]);

        return self::present($row);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Uuid.
     * @param array<string, mixed> $data {name?, tokens?}
     * @return array<string, mixed>
     */
    public function update(Actor $actor, string $uuid, array $data): array
    {
        $table = self::table();
        $row = $this->entity($uuid);
        $errors = [];
        $changes = [];
        if (array_key_exists('name', $data)) {
            $name = self::validName($data['name'], (int)$row->get('id'), $errors);
            if ($name !== (string)$row->get('name')) {
                $changes['name'] = ['from' => $row->get('name'), 'to' => $name];
                $row->set('name', $name);
            }
        }
        $tokens = null;
        if (array_key_exists('tokens', $data)) {
            foreach (ThemeTokens::validate($data['tokens'], false) as $token => $messages) {
                $errors["tokens.{$token}"] = $messages;
            }
            if ($errors === []) {
                $tokens = ThemeTokens::resolve(array_merge((array)$row->get('tokens'), (array)$data['tokens']));
                $changed = array_keys(array_diff_assoc(
                    array_map('strval', $tokens),
                    array_map('strval', (array)$row->get('tokens')),
                ));
                if ($changed !== []) {
                    $changes['tokens'] = $changed;
                    $row->set('tokens', $tokens);
                }
            }
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }
        if ($changes === []) {
            return self::present($row);
        }
        $drafts = TableRegistry::getTableLocator()->get('DesignDrafts');
        $table->getConnection()->transactional(function () use ($table, $row, $tokens, $drafts, $actor): void {
            $table->saveOrFail($row);
            if ($tokens === null) {
                return;
            }
            // The draft follows the custom theme it uses (the live store does not: it keeps its snapshot).
            $draft = $drafts->find()->where(['theme_source' => 'store', 'theme_ref' => $row->get('uuid')])->first();
            if ($draft instanceof EntityInterface) {
                $draft->set('tokens', $tokens);
                $draft->set('revision', (int)$draft->get('revision') + 1);
                $draft->set('updated_by', $actor->staffUserId());
                $drafts->saveOrFail($draft);
            }
        });
        $this->audit->record($actor, 'design.theme_updated', 'store_theme', $uuid, ['changes' => $changes]);

        return self::present($row);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param string $uuid Uuid.
     * @return void
     */
    public function delete(Actor $actor, string $uuid): void
    {
        $row = $this->entity($uuid);
        $inDraft = TableRegistry::getTableLocator()->get('DesignDrafts')->find()
            ->where(['theme_source' => 'store', 'theme_ref' => $uuid])
            ->count() > 0;
        if ($inDraft) {
            throw new ApiException(
                ErrorCode::CONFLICT,
                'The draft design uses this theme. Choose another theme for the draft first.',
                409,
            );
        }
        self::table()->deleteOrFail($row);
        $this->audit->record($actor, 'design.theme_deleted', 'store_theme', $uuid, ['name' => $row->get('name')]);
    }

    /**
     * @param string $uuid Uuid.
     * @return \Cake\Datasource\EntityInterface
     */
    private function entity(string $uuid): EntityInterface
    {
        $row = self::table()->find()->where(['uuid' => $uuid])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Theme not found.', 404);
        }

        return $row;
    }

    /**
     * @param mixed $name Name.
     * @param int|null $exceptId Row being renamed.
     * @param array<string, list<string>> $errors Errors (by reference).
     * @return string
     */
    private static function validName(mixed $name, ?int $exceptId, array &$errors): string
    {
        $name = is_string($name) ? trim($name) : '';
        if ($name === '' || mb_strlen($name) > 60 || preg_match('/[\x00-\x1F\x7F]/', $name)) {
            $errors['name'] = ['Enter a name of at most 60 characters.'];

            return $name;
        }
        $query = self::table()->find()->where(['name' => $name]);
        if ($exceptId !== null) {
            $query->where(['id !=' => $exceptId]);
        }
        if ($query->count() > 0) {
            $errors['name'] = ['You already have a theme with this name.'];
        }

        return $name;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Row.
     * @return array<string, mixed>
     */
    public static function present(EntityInterface $row): array
    {
        $tokens = ThemeTokens::resolve((array)$row->get('tokens'));

        return [
            'source' => 'store',
            'ref' => (string)$row->get('uuid'),
            'uuid' => (string)$row->get('uuid'),
            'name' => (string)$row->get('name'),
            'base_theme' => (string)$row->get('base_theme_code'),
            'tokens' => $tokens,
            'contrast_warnings' => ThemeTokens::contrastWarnings($tokens),
            'modified' => $row->get('modified')?->toIso8601String(),
        ];
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function table(): Table
    {
        return TableRegistry::getTableLocator()->get('StoreThemes');
    }
}
