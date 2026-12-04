<?php
declare(strict_types=1);

namespace App\Settings;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Error\ApiException;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * Store settings of the active store (Phase 04): read with defaults, validate against the
 * SettingsCatalog, save, and audit what changed (old/new values; nothing here is secret).
 */
final class SettingsService
{
    /**
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @return array<string, array<string, mixed>> group => key => value (defaults filled in)
     */
    public function all(): array
    {
        $stored = [];
        foreach (self::table()->find()->disableHydration()->all() as $row) {
            $stored[(string)$row['setting_group']][(string)$row['setting_key']] = $row['setting_value'];
        }
        $out = [];
        foreach (SettingsCatalog::definitions() as $group => $keys) {
            foreach ($keys as $key => $definition) {
                $out[$group][$key] = array_key_exists($key, $stored[$group] ?? [])
                    ? $stored[$group][$key]
                    : $definition['default'];
            }
        }

        return $out;
    }

    /**
     * @param string $group Group.
     * @param string $key Key.
     * @return mixed
     */
    public function get(string $group, string $key): mixed
    {
        return $this->all()[$group][$key] ?? null;
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param array<string, mixed> $changes group => [key => value]
     * @return array<string, array<string, mixed>> All settings after the change.
     */
    public function update(Actor $actor, array $changes): array
    {
        $definitions = SettingsCatalog::definitions();
        $errors = [];
        $clean = [];
        foreach ($changes as $group => $values) {
            if (!isset($definitions[$group]) || !is_array($values)) {
                $errors[(string)$group] = ['Unknown settings group.'];
                continue;
            }
            foreach ($values as $key => $value) {
                $definition = $definitions[$group][$key] ?? null;
                if ($definition === null) {
                    $errors["{$group}.{$key}"] = ['Unknown setting.'];
                    continue;
                }
                $error = self::validate($definition, $value);
                if ($error !== null) {
                    $errors["{$group}.{$key}"] = [$error];
                    continue;
                }
                $clean[$group][$key] = is_string($value) ? trim($value) : $value;
            }
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }

        $before = $this->all();
        $table = self::table();
        $diff = [];
        $table->getConnection()->transactional(function () use ($clean, $before, $table, &$diff): void {
            foreach ($clean as $group => $values) {
                foreach ($values as $key => $value) {
                    if (($before[$group][$key] ?? null) === $value) {
                        continue;
                    }
                    $row = $table->find()->where(['setting_group' => $group, 'setting_key' => $key])->first();
                    $row ??= $table->newEntity(
                        ['setting_group' => $group, 'setting_key' => $key],
                        ['accessibleFields' => ['*' => true]],
                    );
                    $row->set('setting_value', $value);
                    $table->saveOrFail($row);
                    $diff["{$group}.{$key}"] = ['from' => $before[$group][$key] ?? null, 'to' => $value];
                }
            }
        });
        if ($diff !== []) {
            $this->audit->record($actor, 'settings.updated', 'settings', null, ['changes' => $diff]);
        }

        return $this->all();
    }

    /**
     * @param array{type: string, default: mixed, label: string, max?: int, required?: bool, options?: string} $definition Definition.
     * @param mixed $value Value.
     * @return string|null Error message.
     */
    private static function validate(array $definition, mixed $value): ?string
    {
        if (!is_string($value)) {
            return 'Enter text.';
        }
        $value = trim($value);
        $required = $definition['required'] ?? false;
        if ($value === '') {
            return $required ? 'This field is required.' : null;
        }
        $max = $definition['max'] ?? 254;
        if (mb_strlen($value) > $max) {
            return "Use at most {$max} characters.";
        }

        return match ($definition['type']) {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) === false ? 'Enter a valid email address.' : null,
            'phone' => preg_match('/^\+?[0-9 ()\-.]{5,30}$/', $value) ? null : 'Enter a valid phone number.',
            'url' => preg_match('~^https?://[^\s/$.?#][^\s]*$~i', $value) && strlen($value) <= 254
                ? null
                : 'Enter a full web address starting with https://.',
            'enum' => array_key_exists($value, SettingsCatalog::options((string)($definition['options'] ?? '')))
                ? null
                : 'Choose one of the listed values.',
            default => null,
        };
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function table(): Table
    {
        return TableRegistry::getTableLocator()->get('SiteSettings');
    }
}
