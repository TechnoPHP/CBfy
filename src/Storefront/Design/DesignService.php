<?php
declare(strict_types=1);

namespace App\Storefront\Design;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * The store's design (Phase 05): layout + layout settings + theme colors.
 *
 * - One DRAFT per store (design_drafts). Changes go there; the public storefront never reads it.
 * - PUBLISH copies the draft into design_publications as the next version (with a snapshot of the
 *   theme colors). The live design is the highest version.
 * - ROLLBACK publishes a copy of an old version as a new version; history is never rewritten.
 */
final class DesignService
{
    /**
     * @param \App\Storefront\Design\DesignCatalog $catalog Catalog.
     * @param \App\Storefront\Design\StoreThemeService $storeThemes Store themes.
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(
        private readonly DesignCatalog $catalog,
        private readonly StoreThemeService $storeThemes,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Everything the admin needs to choose: layouts, themes, the live version and the draft state.
     *
     * @return array<string, mixed>
     */
    public function library(): array
    {
        $layouts = [];
        foreach ($this->catalog->layouts() as $layout) {
            $layouts[] = $layout->toArray() + [
                'theme_codes' => array_keys($this->catalog->themesFor($layout)),
            ];
        }
        $themes = array_values(array_map(fn(ThemeDefinition $t): array => $t->toArray(), $this->catalog->themes()));
        $draft = $this->draft();

        return [
            'layouts' => $layouts,
            'themes' => $themes,
            'store_themes' => $this->storeThemes->list(),
            'fonts' => ThemeTokens::fontOptions(),
            'tokens' => ThemeTokens::definitions(),
            'social_networks' => LayoutSettingsValidator::SOCIAL_NETWORKS,
            'live' => $this->liveSummary(),
            'draft' => [
                'revision' => $draft['revision'],
                'layout_code' => $draft['layout_code'],
                'theme' => $draft['theme'],
                'has_changes' => $draft['has_changes'],
            ],
        ];
    }

    /**
     * The draft, resolved: created from the live design (or the defaults) until first saved.
     *
     * @return array<string, mixed>
     */
    public function draft(): array
    {
        $row = self::drafts()->find()->orderBy(['id' => 'ASC'])->first();
        $live = $this->live();
        if (!$row instanceof EntityInterface) {
            $state = [
                'layout_code' => $live['layout_code'],
                'all_settings' => [$live['layout_code'] => $live['layout_settings']],
                'theme_source' => $live['theme']['source'],
                'theme_ref' => $live['theme']['ref'],
                'tokens' => $live['tokens'],
                'revision' => 0,
                'modified' => null,
            ];
        } else {
            $state = [
                'layout_code' => (string)$row->get('layout_code'),
                'all_settings' => (array)$row->get('layout_settings'),
                'theme_source' => (string)$row->get('theme_source'),
                'theme_ref' => (string)$row->get('theme_ref'),
                'tokens' => ThemeTokens::resolve((array)$row->get('tokens')),
                'revision' => (int)$row->get('revision'),
                'modified' => $row->get('modified')?->toIso8601String(),
            ];
        }
        $layout = $this->catalog->layout($state['layout_code']) ?? $this->defaultLayout();
        $settings = LayoutSettingsValidator::resolve(
            $layout->settings,
            $state['all_settings'][$layout->code] ?? [],
            $this->assetLookup(),
        );
        $theme = $this->themeSummary($state['theme_source'], $state['theme_ref'], $state['tokens']);
        $draft = [
            'revision' => $state['revision'],
            'layout_code' => $layout->code,
            'layout_settings' => $settings,
            'theme' => $theme,
            'tokens' => $state['tokens'],
            'contrast_warnings' => ThemeTokens::contrastWarnings($state['tokens']),
            'modified' => $state['modified'],
        ];
        $draft['has_changes'] = $live['version'] === null
            ? $state['revision'] > 0
            : !self::sameDesign($draft, $live);
        $draft['problems'] = $this->problems($layout, $theme);

        return $draft;
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param array<string, mixed> $changes {revision, layout_code?, layout_settings?, theme?: {source, ref}, tokens?}
     * @return array<string, mixed> The draft after saving.
     */
    public function saveDraft(Actor $actor, array $changes): array
    {
        $current = $this->draft();
        $this->checkRevision($changes['revision'] ?? null, $current['revision']);
        $errors = [];

        $layoutCode = $current['layout_code'];
        if (array_key_exists('layout_code', $changes)) {
            $layout = is_string($changes['layout_code']) ? $this->catalog->layout($changes['layout_code']) : null;
            if ($layout === null) {
                $errors['layout_code'] = ['Choose one of the available layouts.'];
            } else {
                $layoutCode = $layout->code;
            }
        }
        $layout = $this->catalog->layout($layoutCode) ?? $this->defaultLayout();

        $row = self::drafts()->find()->orderBy(['id' => 'ASC'])->first();
        $allSettings = $row instanceof EntityInterface
            ? (array)$row->get('layout_settings')
            : [$current['layout_code'] => $current['layout_settings']];
        $settings = LayoutSettingsValidator::resolve(
            $layout->settings,
            $allSettings[$layout->code] ?? [],
            $this->assetLookup(),
        );
        if (array_key_exists('layout_settings', $changes)) {
            [$settingErrors, $clean] = LayoutSettingsValidator::validate(
                $layout->settings,
                $changes['layout_settings'],
                $this->assetLookup(),
            );
            foreach ($settingErrors as $key => $messages) {
                $errors["layout_settings.{$key}"] = $messages;
            }
            foreach ($clean as $group => $values) {
                $settings[$group] = array_merge($settings[$group], $values);
            }
        }

        $themeSource = $current['theme']['source'];
        $themeRef = $current['theme']['ref'];
        $tokens = $current['tokens'];
        if (array_key_exists('theme', $changes)) {
            $theme = $this->findTheme($changes['theme']);
            if ($theme === null) {
                $errors['theme'] = ['Choose one of the available themes.'];
            } else {
                [$themeSource, $themeRef, $tokens] = [$theme['source'], $theme['ref'], $theme['tokens']];
            }
        }
        if (array_key_exists('tokens', $changes)) {
            foreach (ThemeTokens::validate($changes['tokens'], false) as $token => $messages) {
                $errors["tokens.{$token}"] = $messages;
            }
            if (!isset($errors['tokens'])) {
                $tokens = ThemeTokens::resolve(array_merge($tokens, (array)$changes['tokens']));
            }
        }
        if ($errors === [] && !$this->compatible($layout, $themeSource, $themeRef)) {
            $errors['theme'] = ["The {$layout->name} layout doesn't offer this theme. Choose another theme."];
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }

        $allSettings[$layout->code] = $settings;
        $before = $current;
        $drafts = self::drafts();
        $drafts->getConnection()->transactional(function () use (
            $drafts,
            $actor,
            $layout,
            $allSettings,
            $themeSource,
            $themeRef,
            $tokens,
            $current,
        ): void {
            $row = $drafts->find()->orderBy(['id' => 'ASC'])->epilog('FOR UPDATE')->first();
            if ($row instanceof EntityInterface && (int)$row->get('revision') !== $current['revision']) {
                throw self::stale();
            }
            $row ??= $drafts->newEmptyEntity();
            $row->patch([
                'layout_code' => $layout->code,
                'layout_settings' => $allSettings,
                'theme_source' => $themeSource,
                'theme_ref' => $themeRef,
                'tokens' => $tokens,
                'revision' => $current['revision'] + 1,
                'updated_by' => $actor->staffUserId(),
            ], ['guard' => false]);
            $drafts->saveOrFail($row);
        });
        $after = $this->draft();
        $this->audit->record($actor, 'design.draft_saved', 'design', 'draft', [
            'revision' => $after['revision'],
            'changes' => self::diff($before, $after),
        ]);

        return $after;
    }

    /**
     * Reset the draft to the live design.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @return array<string, mixed>
     */
    public function discardDraft(Actor $actor): array
    {
        $drafts = self::drafts();
        $drafts->deleteAll(['1 = 1']);
        $this->audit->record($actor, 'design.draft_discarded', 'design', 'draft');

        return $this->draft();
    }

    /**
     * Publish the draft as the next version.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param mixed $revision Draft revision the admin saw.
     * @param mixed $note Optional note.
     * @return array<string, mixed> The new publication.
     */
    public function publish(Actor $actor, mixed $revision, mixed $note): array
    {
        $draft = $this->draft();
        $this->checkRevision($revision, $draft['revision']);
        $note = self::validNote($note);
        if ($draft['problems'] !== []) {
            throw ApiException::validation(
                ['design' => $draft['problems']],
                'The draft design cannot be published yet.',
            );
        }
        $layout = $this->catalog->layout($draft['layout_code']);
        assert($layout instanceof LayoutDefinition);
        $publication = $this->insertPublication($actor, [
            'layout_code' => $layout->code,
            'layout_version' => $layout->version,
            'layout_settings' => $draft['layout_settings'],
            'theme_source' => $draft['theme']['source'],
            'theme_ref' => $draft['theme']['ref'],
            'theme_name' => $draft['theme']['name'],
            'tokens' => $draft['tokens'],
            'source' => 'publish',
            'rolled_back_from' => null,
            'note' => $note,
        ], function () use ($draft): void {
            $row = self::drafts()->find()->orderBy(['id' => 'ASC'])->epilog('FOR UPDATE')->first();
            if ($row instanceof EntityInterface && (int)$row->get('revision') !== $draft['revision']) {
                throw self::stale();
            }
        });
        $this->audit->record($actor, 'design.published', 'design', (string)$publication['version'], [
            'layout' => $publication['layout_code'],
            'theme' => $publication['theme']['name'],
        ]);

        return $publication;
    }

    /**
     * Publish a copy of an old version.
     *
     * @param \App\Auth\Actor $actor Actor.
     * @param int $version Version to restore.
     * @param mixed $note Optional note.
     * @return array<string, mixed>
     */
    public function rollback(Actor $actor, int $version, mixed $note): array
    {
        $old = self::publications()->find()->where(['version_no' => $version])->first();
        if (!$old instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Version not found.', 404);
        }
        $note = self::validNote($note);
        $layout = $this->catalog->layout((string)$old->get('layout_code'));
        if ($layout === null) {
            throw ApiException::validation(
                ['version' => ['The layout of this version is no longer available, so it cannot be restored.']],
            );
        }
        $publication = $this->insertPublication($actor, [
            'layout_code' => $layout->code,
            'layout_version' => $layout->version,
            'layout_settings' => LayoutSettingsValidator::resolve(
                $layout->settings,
                $old->get('layout_settings'),
                $this->assetLookup(),
            ),
            'theme_source' => $old->get('theme_source'),
            'theme_ref' => $old->get('theme_ref'),
            'theme_name' => $old->get('theme_name'),
            'tokens' => ThemeTokens::resolve((array)$old->get('tokens')),
            'source' => 'rollback',
            'rolled_back_from' => $version,
            'note' => $note,
        ]);
        $this->audit->record($actor, 'design.rolled_back', 'design', (string)$publication['version'], [
            'restored_version' => $version,
        ]);

        return $publication;
    }

    /**
     * @param int $page Page.
     * @param int $perPage Per page.
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function history(int $page, int $perPage): array
    {
        $query = self::publications()->find()->orderBy(['version_no' => 'DESC']);
        $total = $query->count();
        $max = self::publications()->find()->select(['v' => 'MAX(version_no)'])->disableHydration()->first();
        $live = $total > 0 && is_array($max) ? (int)($max['v'] ?? 0) : null;
        $names = $this->staffNames();
        $items = [];
        foreach ($query->limit($perPage)->page($page)->all() as $row) {
            $item = self::presentPublication($row, $this->catalog);
            $item['live'] = $item['version'] === $live;
            $item['published_by_name'] = $names[(int)$row->get('published_by')] ?? null;
            $items[] = $item;
        }

        return [$items, $total];
    }

    /**
     * The design the public storefront renders: the highest version, or the defaults.
     *
     * @return array<string, mixed>
     */
    public function live(): array
    {
        $row = self::publications()->find()->orderBy(['version_no' => 'DESC'])->first();
        if ($row instanceof EntityInterface) {
            $layout = $this->catalog->layout((string)$row->get('layout_code'));
            if ($layout !== null) {
                return [
                    'version' => (int)$row->get('version_no'),
                    'layout_code' => $layout->code,
                    'layout_settings' => LayoutSettingsValidator::resolve(
                        $layout->settings,
                        $row->get('layout_settings'),
                    ),
                    'theme' => [
                        'source' => (string)$row->get('theme_source'),
                        'ref' => (string)$row->get('theme_ref'),
                        'name' => (string)$row->get('theme_name'),
                    ],
                    'tokens' => ThemeTokens::resolve((array)$row->get('tokens')),
                    'published_at' => $row->get('published_at')?->toIso8601String(),
                ];
            }
            Log::warning('Published layout is not installed; showing the default design.', [
                'layout' => $row->get('layout_code'),
            ]);
        }

        return $this->defaults();
    }

    /**
     * A specific published version (for previews).
     *
     * @param int $version Version.
     * @return array<string, mixed>|null
     */
    public function version(int $version): ?array
    {
        $row = self::publications()->find()->where(['version_no' => $version])->first();
        if (!$row instanceof EntityInterface) {
            return null;
        }
        $layout = $this->catalog->layout((string)$row->get('layout_code'));
        if ($layout === null) {
            return null;
        }

        return [
            'version' => $version,
            'layout_code' => $layout->code,
            'layout_settings' => LayoutSettingsValidator::resolve(
                $layout->settings,
                $row->get('layout_settings'),
            ),
            'theme' => [
                'source' => $row->get('theme_source'),
                'ref' => $row->get('theme_ref'),
                'name' => $row->get('theme_name'),
            ],
            'tokens' => ThemeTokens::resolve((array)$row->get('tokens')),
        ];
    }

    /**
     * A design for the "try-on" preview: a layout + theme combination, with the draft's settings
     * for that layout (or its defaults). Reads only; never writes.
     *
     * @param string $layoutCode Layout code.
     * @param mixed $themeRef "platform:<code>" or "store:<uuid>" or "draft".
     * @param array<string, mixed> $tokenOverrides Unsaved color changes from the theme editor (validated).
     * @return array<string, mixed>|null Null when the layout or theme is unknown or not compatible,
     *   or the overrides are invalid.
     */
    public function combination(string $layoutCode, mixed $themeRef, array $tokenOverrides = []): ?array
    {
        if ($tokenOverrides !== [] && ThemeTokens::validate($tokenOverrides, false) !== []) {
            return null;
        }
        $layout = $this->catalog->layout($layoutCode);
        if ($layout === null || !is_string($themeRef)) {
            return null;
        }
        $draft = $this->draft();
        if ($themeRef === 'draft') {
            $theme = [
                'source' => $draft['theme']['source'],
                'ref' => $draft['theme']['ref'],
                'tokens' => $draft['tokens'],
            ];
        } else {
            [$source, $ref] = array_pad(explode(':', $themeRef, 2), 2, '');
            $theme = $this->findTheme(['source' => $source, 'ref' => $ref]);
        }
        if ($theme === null || !$this->compatible($layout, $theme['source'], $theme['ref'])) {
            return null;
        }
        $row = self::drafts()->find()->orderBy(['id' => 'ASC'])->first();
        $stored = $row instanceof EntityInterface ? ((array)$row->get('layout_settings'))[$layout->code] ?? [] : [];
        if ($stored === [] && $draft['layout_code'] === $layout->code) {
            $stored = $draft['layout_settings'];
        }

        return [
            'version' => null,
            'layout_code' => $layout->code,
            'layout_settings' => LayoutSettingsValidator::resolve($layout->settings, $stored, $this->assetLookup()),
            'theme' => $theme,
            'tokens' => ThemeTokens::resolve(array_merge($theme['tokens'], $tokenOverrides)),
        ];
    }

    /**
     * @return \App\Storefront\Design\LayoutDefinition
     */
    public function defaultLayout(): LayoutDefinition
    {
        $layout = $this->catalog->layout(DesignCatalog::DEFAULT_LAYOUT)
            ?? array_values($this->catalog->layouts())[0]
            ?? null;
        if ($layout === null) {
            throw new ApiException(ErrorCode::SERVICE_UNAVAILABLE, 'No storefront layout is installed.', 503);
        }

        return $layout;
    }

    /**
     * @return array<string, mixed>
     */
    private function defaults(): array
    {
        $layout = $this->defaultLayout();
        $theme = $this->catalog->theme(DesignCatalog::DEFAULT_THEME);
        if ($theme === null || !$this->catalog->layoutAccepts($layout, $theme->code)) {
            $theme = array_values($this->catalog->themesFor($layout))[0] ?? null;
        }
        if ($theme === null) {
            throw new ApiException(ErrorCode::SERVICE_UNAVAILABLE, 'No storefront theme is installed.', 503);
        }

        return [
            'version' => null,
            'layout_code' => $layout->code,
            'layout_settings' => LayoutSettingsValidator::resolve($layout->settings, []),
            'theme' => ['source' => 'platform', 'ref' => $theme->code, 'name' => $theme->name],
            'tokens' => $theme->tokens,
            'published_at' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function liveSummary(): array
    {
        $live = $this->live();
        $layout = $this->catalog->layout($live['layout_code']);

        return [
            'version' => $live['version'],
            'layout_code' => $live['layout_code'],
            'layout_name' => $layout?->name,
            'theme' => $live['theme'],
            'published_at' => $live['published_at'],
        ];
    }

    /**
     * @param array<string, mixed> $values Publication values.
     * @param callable|null $guard Extra check inside the transaction.
     * @return array<string, mixed>
     */
    private function insertPublication(Actor $actor, array $values, ?callable $guard = null): array
    {
        $table = self::publications();
        $connection = $table->getConnection();
        $row = $connection->transactional(function () use ($table, $values, $guard, $actor): EntityInterface {
            if ($guard !== null) {
                $guard();
            }
            $max = $table->find()->select(['v' => 'MAX(version_no)'])->epilog('FOR UPDATE')
                ->disableHydration()->first();
            $row = $table->newEmptyEntity();
            $row->patch($values + [
                'version_no' => (int)($max['v'] ?? 0) + 1,
                'published_by' => $actor->staffUserId(),
                'published_at' => DateTime::now(),
            ], ['guard' => false]);

            return $table->saveOrFail($row);
        });

        return self::presentPublication($row, $this->catalog) + ['live' => true];
    }

    /**
     * @param mixed $theme {source, ref}
     * @return array{source: string, ref: string, name: string, tokens: array<string, string|int>, base: string}|null
     */
    private function findTheme(mixed $theme): ?array
    {
        if (!is_array($theme) || !is_string($theme['source'] ?? null) || !is_string($theme['ref'] ?? null)) {
            return null;
        }
        if ($theme['source'] === 'platform') {
            $definition = $this->catalog->theme($theme['ref']);

            return $definition === null ? null : [
                'source' => 'platform',
                'ref' => $definition->code,
                'name' => $definition->name,
                'tokens' => $definition->tokens,
                'base' => $definition->code,
            ];
        }
        if ($theme['source'] === 'store' && preg_match('/^[0-9a-f-]{36}$/', $theme['ref'])) {
            $stored = $this->storeThemes->find($theme['ref']);

            return $stored === null ? null : [
                'source' => 'store',
                'ref' => $stored['uuid'],
                'name' => $stored['name'],
                'tokens' => $stored['tokens'],
                'base' => $stored['base_theme'],
            ];
        }

        return null;
    }

    /**
     * @param \App\Storefront\Design\LayoutDefinition $layout Layout.
     * @param string $source platform|store
     * @param string $ref Code or uuid.
     * @return bool
     */
    private function compatible(LayoutDefinition $layout, string $source, string $ref): bool
    {
        $theme = $this->findTheme(['source' => $source, 'ref' => $ref]);

        return $theme !== null && $this->catalog->layoutAccepts($layout, $theme['base']);
    }

    /**
     * @param string $source Source.
     * @param string $ref Ref.
     * @param array<string, string|int> $tokens Draft tokens.
     * @return array<string, mixed>
     */
    private function themeSummary(string $source, string $ref, array $tokens): array
    {
        $theme = $this->findTheme(['source' => $source, 'ref' => $ref]);
        if ($theme === null) {
            return [
                'source' => $source,
                'ref' => $ref,
                'name' => 'Custom colors',
                'base' => null,
                'customised' => true,
                'exists' => false,
            ];
        }
        $customised = array_map('strval', $theme['tokens']) != array_map('strval', $tokens);

        return [
            'source' => $theme['source'],
            'ref' => $theme['ref'],
            'name' => $theme['name'] . ($customised ? ' (customised)' : ''),
            'base' => $theme['base'],
            'customised' => $customised,
            'exists' => true,
        ];
    }

    /**
     * @param \App\Storefront\Design\LayoutDefinition $layout Layout.
     * @param array<string, mixed> $theme Theme summary.
     * @return list<string>
     */
    private function problems(LayoutDefinition $layout, array $theme): array
    {
        if (!$theme['exists']) {
            return ['The theme chosen for the draft no longer exists. Choose another theme.'];
        }
        if (!$this->compatible($layout, $theme['source'], $theme['ref'])) {
            return ["The {$layout->name} layout doesn't offer the chosen theme. Choose another theme."];
        }

        return [];
    }

    /**
     * @return callable(int): ?string
     */
    private function assetLookup(): callable
    {
        $kinds = null;

        return function (int $id) use (&$kinds): ?string {
            $kinds ??= TableRegistry::getTableLocator()->get('StorefrontAssets')
                ->find('list', keyField: 'id', valueField: 'kind')
                ->toArray();

            return isset($kinds[$id]) ? (string)$kinds[$id] : null;
        };
    }

    /**
     * @return array<int, string>
     */
    private function staffNames(): array
    {
        return array_map('strval', TableRegistry::getTableLocator()->get('StaffUsers')
            ->find('list', keyField: 'id', valueField: 'name')->toArray());
    }

    /**
     * @param mixed $revision Revision from the client.
     * @param int $current Current revision.
     * @return void
     */
    private function checkRevision(mixed $revision, int $current): void
    {
        if (!is_int($revision) || $revision < 0) {
            throw ApiException::validation(['revision' => ['Send the draft revision you are editing.']]);
        }
        if ($revision !== $current) {
            throw self::stale();
        }
    }

    /**
     * @return \App\Error\ApiException
     */
    private static function stale(): ApiException
    {
        return new ApiException(
            ErrorCode::CONFLICT,
            'Someone else changed the draft design. Reload to see their changes.',
            409,
            ['reason' => 'stale_revision'],
        );
    }

    /**
     * @param mixed $note Note.
     * @return string|null
     */
    private static function validNote(mixed $note): ?string
    {
        if ($note === null || $note === '') {
            return null;
        }
        if (!is_string($note) || mb_strlen(trim($note)) > 255 || preg_match('/[\x00-\x1F\x7F]/', $note)) {
            throw ApiException::validation(['note' => ['Use at most 255 characters on one line.']]);
        }

        return trim($note);
    }

    /**
     * @param array<string, mixed> $a Design.
     * @param array<string, mixed> $b Design.
     * @return bool
     */
    private static function sameDesign(array $a, array $b): bool
    {
        return $a['layout_code'] === $b['layout_code']
            && $a['theme']['source'] === $b['theme']['source']
            && $a['theme']['ref'] === $b['theme']['ref']
            && array_map('strval', $a['tokens']) == array_map('strval', $b['tokens'])
            && json_encode($a['layout_settings']) === json_encode($b['layout_settings']);
    }

    /**
     * Audit diff (no secrets exist in designs).
     *
     * @param array<string, mixed> $before Draft before.
     * @param array<string, mixed> $after Draft after.
     * @return array<string, mixed>
     */
    private static function diff(array $before, array $after): array
    {
        $out = [];
        if ($before['layout_code'] !== $after['layout_code']) {
            $out['layout'] = ['from' => $before['layout_code'], 'to' => $after['layout_code']];
        }
        if ($before['theme']['ref'] !== $after['theme']['ref']) {
            $out['theme'] = ['from' => $before['theme']['name'], 'to' => $after['theme']['name']];
        }
        $tokens = array_keys(array_diff_assoc(
            array_map('strval', $after['tokens']),
            array_map('strval', $before['tokens']),
        ));
        if ($tokens !== []) {
            $out['colors'] = $tokens;
        }
        if ($before['layout_code'] === $after['layout_code']) {
            $changed = [];
            foreach ($after['layout_settings'] as $group => $values) {
                foreach ($values as $key => $value) {
                    if (($before['layout_settings'][$group][$key] ?? null) !== $value) {
                        $changed[] = "{$group}.{$key}";
                    }
                }
            }
            if ($changed !== []) {
                $out['settings'] = $changed;
            }
        }

        return $out;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Publication.
     * @param \App\Storefront\Design\DesignCatalog $catalog Catalog.
     * @return array<string, mixed>
     */
    private static function presentPublication(EntityInterface $row, DesignCatalog $catalog): array
    {
        $layout = $catalog->layout((string)$row->get('layout_code'));

        return [
            'version' => (int)$row->get('version_no'),
            'layout_code' => (string)$row->get('layout_code'),
            'layout_name' => $layout !== null ? $layout->name : (string)$row->get('layout_code'),
            'layout_available' => $layout !== null,
            'theme' => [
                'source' => (string)$row->get('theme_source'),
                'ref' => (string)$row->get('theme_ref'),
                'name' => (string)$row->get('theme_name'),
            ],
            'tokens' => ThemeTokens::resolve((array)$row->get('tokens')),
            'source' => (string)$row->get('source'),
            'rolled_back_from' => $row->get('rolled_back_from') === null ? null : (int)$row->get('rolled_back_from'),
            'note' => $row->get('note'),
            'published_by' => $row->get('published_by') === null ? null : (int)$row->get('published_by'),
            'published_at' => $row->get('published_at')?->toIso8601String(),
        ];
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function drafts(): Table
    {
        return TableRegistry::getTableLocator()->get('DesignDrafts');
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function publications(): Table
    {
        return TableRegistry::getTableLocator()->get('DesignPublications');
    }
}
