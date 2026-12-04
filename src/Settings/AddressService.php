<?php
declare(strict_types=1);

namespace App\Settings;

use App\Auth\Actor;
use App\Auth\AuditLogger;
use App\Error\ApiException;
use App\Error\ErrorCode;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * Business addresses of the active store (Phase 04). Exactly one address is primary while any
 * exist: the first one becomes primary, making another primary unsets the previous one, and
 * deleting the primary promotes the oldest remaining address.
 */
final class AddressService
{
    public const TYPES = ['registered', 'warehouse', 'pickup', 'other'];

    private const FIELDS = [
        'label',
        'type',
        'line1',
        'line2',
        'city',
        'region',
        'postal_code',
        'country_code',
        'phone',
        'is_primary',
    ];

    /**
     * @param \App\Auth\AuditLogger $audit Audit.
     */
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $out = [];
        foreach (self::table()->find()->orderBy(['is_primary' => 'DESC', 'id' => 'ASC'])->all() as $row) {
            $out[] = self::present($row);
        }

        return $out;
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param array<string, mixed> $data Address fields.
     * @return array<string, mixed>
     */
    public function create(Actor $actor, array $data): array
    {
        $values = self::validated($data, true);
        $table = self::table();
        $saved = $table->getConnection()->transactional(function () use ($table, $values): EntityInterface {
            $first = $table->find()->count() === 0;
            $values['is_primary'] = $first || ($values['is_primary'] ?? false);
            if ($values['is_primary'] && !$first) {
                $table->updateAll(['is_primary' => false], ['is_primary' => true]);
            }

            return $table->saveOrFail($table->newEntity($values, ['accessibleFields' => ['*' => true]]));
        });
        $this->audit->record($actor, 'address.created', 'address', $saved->get('id'), [
            'label' => $saved->get('label'),
        ]);

        return self::present($saved);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param int $id Address id.
     * @param array<string, mixed> $data Fields to change.
     * @return array<string, mixed>
     */
    public function update(Actor $actor, int $id, array $data): array
    {
        $table = self::table();
        $row = $this->entity($id);
        $values = self::validated($data, false);
        if (array_key_exists('is_primary', $values) && $values['is_primary'] === false && $row->get('is_primary')) {
            throw ApiException::validation(['is_primary' => ['Make another address primary instead.']]);
        }
        $changed = [];
        foreach ($values as $field => $value) {
            if ($row->get($field) !== $value) {
                $changed[] = $field;
            }
        }
        $table->getConnection()->transactional(function () use ($table, $row, $values): void {
            if (($values['is_primary'] ?? false) === true) {
                $table->updateAll(['is_primary' => false], ['is_primary' => true, 'id !=' => $row->get('id')]);
            }
            $row->set($values);
            $table->saveOrFail($row);
        });
        if ($changed !== []) {
            $this->audit->record($actor, 'address.updated', 'address', $id, ['fields' => $changed]);
        }

        return self::present($row);
    }

    /**
     * @param \App\Auth\Actor $actor Actor.
     * @param int $id Address id.
     * @return void
     */
    public function delete(Actor $actor, int $id): void
    {
        $table = self::table();
        $row = $this->entity($id);
        $table->getConnection()->transactional(function () use ($table, $row): void {
            $table->deleteOrFail($row);
            if ($row->get('is_primary')) {
                $next = $table->find()->orderBy(['id' => 'ASC'])->first();
                if ($next instanceof EntityInterface) {
                    $next->set('is_primary', true);
                    $table->saveOrFail($next);
                }
            }
        });
        $this->audit->record($actor, 'address.deleted', 'address', $id, ['label' => $row->get('label')]);
    }

    /**
     * @param array<string, mixed> $data Input.
     * @param bool $creating All required fields must be present.
     * @return array<string, mixed>
     */
    private static function validated(array $data, bool $creating): array
    {
        $rules = [
            'label' => [true, 100], 'line1' => [true, 200], 'line2' => [false, 200], 'city' => [true, 100],
            'region' => [false, 100], 'postal_code' => [false, 20], 'phone' => [false, 30],
        ];
        $errors = [];
        $out = [];
        foreach ($rules as $field => [$required, $max]) {
            if (!array_key_exists($field, $data)) {
                if ($creating && $required) {
                    $errors[$field] = ['This field is required.'];
                }
                continue;
            }
            $value = $data[$field];
            $value = is_string($value) ? trim($value) : ($value === null ? '' : null);
            if ($value === null) {
                $errors[$field] = ['Enter text.'];
            } elseif ($value === '' && $required) {
                $errors[$field] = ['This field is required.'];
            } elseif (mb_strlen($value) > $max) {
                $errors[$field] = ["Use at most {$max} characters."];
            } else {
                $out[$field] = $value === '' ? null : $value;
            }
        }
        if (array_key_exists('type', $data) || $creating) {
            $type = $data['type'] ?? null;
            if (!in_array($type, self::TYPES, true)) {
                $errors['type'] = ['Choose registered office, warehouse, pick-up point or other.'];
            } else {
                $out['type'] = $type;
            }
        }
        if (array_key_exists('country_code', $data) || $creating) {
            $country = is_string($data['country_code'] ?? null) ? strtoupper(trim($data['country_code'])) : '';
            if (!array_key_exists($country, SettingsCatalog::options('countries'))) {
                $errors['country_code'] = ['Choose a country.'];
            } else {
                $out['country_code'] = $country;
            }
        }
        if (isset($out['phone']) && !preg_match('/^\+?[0-9 ()\-.]{5,30}$/', $out['phone'])) {
            $errors['phone'] = ['Enter a valid phone number.'];
        }
        if (array_key_exists('is_primary', $data)) {
            if (!is_bool($data['is_primary'])) {
                $errors['is_primary'] = ['Must be true or false.'];
            } else {
                $out['is_primary'] = $data['is_primary'];
            }
        }
        if ($errors !== []) {
            throw ApiException::validation($errors);
        }

        return array_intersect_key($out, array_flip(self::FIELDS));
    }

    /**
     * @param \Cake\Datasource\EntityInterface $row Row.
     * @return array<string, mixed>
     */
    private static function present(EntityInterface $row): array
    {
        $out = ['id' => (int)$row->get('id')];
        foreach (self::FIELDS as $field) {
            $out[$field] = $field === 'is_primary' ? (bool)$row->get($field) : $row->get($field);
        }

        return $out;
    }

    /**
     * @param int $id Id.
     * @return \Cake\Datasource\EntityInterface
     */
    private function entity(int $id): EntityInterface
    {
        $row = self::table()->find()->where(['id' => $id])->first();
        if (!$row instanceof EntityInterface) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'Address not found.', 404);
        }

        return $row;
    }

    /**
     * @return \Cake\ORM\Table
     */
    private static function table(): Table
    {
        return TableRegistry::getTableLocator()->get('BusinessAddresses');
    }
}
