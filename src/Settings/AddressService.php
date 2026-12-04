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
 * Store LOCATIONS (Phase 04 business addresses, extended in Phase 05 Addendum A, P5-D10).
 *
 * - Exactly one location is primary while any exist: the first one becomes primary, making another
 *   primary unsets the previous one, and deleting the primary promotes the oldest remaining one.
 *   The primary location must stay active.
 * - Types: registered office, shop/branch ("store"), warehouse, pickup point, other.
 * - Each location: contacts, optional map pin, weekly opening hours, and what the storefront shows
 *   (footer, "Our stores" locator). pickup_available is used by checkout/shipping later (CR-02).
 */
final class AddressService
{
    public const TYPES = ['registered', 'store', 'warehouse', 'pickup', 'other'];

    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    private const FLAGS = ['is_primary', 'show_in_footer', 'show_in_locator', 'pickup_available', 'is_active'];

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
        'email',
        'latitude',
        'longitude',
        'opening_hours',
        'is_primary',
        'show_in_footer',
        'show_in_locator',
        'pickup_available',
        'is_active',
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
     * Active locations for the storefront: those shown in the footer and in the "Our stores" locator.
     *
     * @return array{footer: list<array<string, mixed>>, locator: list<array<string, mixed>>}
     */
    public function storefront(): array
    {
        $out = ['footer' => [], 'locator' => []];
        $rows = self::table()->find()
            ->where(['is_active' => true])
            ->orderBy(['is_primary' => 'DESC', 'id' => 'ASC'])
            ->all();
        foreach ($rows as $row) {
            $location = self::present($row);
            if ($location['show_in_footer']) {
                $out['footer'][] = $location;
            }
            if ($location['show_in_locator']) {
                $out['locator'][] = $location;
            }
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
            // Defaults: shown in the footer when primary; active.
            $values['show_in_footer'] ??= $values['is_primary'];
            $values['is_active'] ??= true;
            if ($values['is_primary'] && $values['is_active'] === false) {
                throw ApiException::validation(['is_active' => ['The primary location must be active.']]);
            }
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
        $primary = $values['is_primary'] ?? (bool)$row->get('is_primary');
        $active = $values['is_active'] ?? (bool)$row->get('is_active');
        if ($primary && !$active) {
            throw ApiException::validation(['is_active' => ['The primary location must be active.']]);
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
            $row->patch($values, ['guard' => false]);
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
                $errors['type'] = ['Choose registered office, shop or branch, warehouse, pick-up point or other.'];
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
        foreach (self::FLAGS as $flag) {
            if (!array_key_exists($flag, $data)) {
                continue;
            }
            if (!is_bool($data[$flag])) {
                $errors[$flag] = ['Must be true or false.'];
            } else {
                $out[$flag] = $data[$flag];
            }
        }
        if (array_key_exists('email', $data)) {
            $email = is_string($data['email']) ? trim($data['email']) : ($data['email'] === null ? '' : null);
            $invalid = $email !== null && $email !== ''
                && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254);
            if ($email === null || $invalid) {
                $errors['email'] = ['Enter a valid email address.'];
            } else {
                $out['email'] = $email === '' ? null : $email;
            }
        }
        $hasLat = array_key_exists('latitude', $data);
        $hasLng = array_key_exists('longitude', $data);
        if ($hasLat || $hasLng) {
            $lat = $data['latitude'] ?? null;
            $lng = $data['longitude'] ?? null;
            $blank = fn(mixed $v): bool => $v === null || $v === '';
            if ($blank($lat) && $blank($lng)) {
                $out['latitude'] = null;
                $out['longitude'] = null;
            } elseif (!is_numeric($lat) || (float)$lat < -90 || (float)$lat > 90) {
                $errors['latitude'] = ['Enter a latitude between -90 and 90 (with the longitude).'];
            } elseif (!is_numeric($lng) || (float)$lng < -180 || (float)$lng > 180) {
                $errors['longitude'] = ['Enter a longitude between -180 and 180 (with the latitude).'];
            } else {
                $out['latitude'] = round((float)$lat, 6);
                $out['longitude'] = round((float)$lng, 6);
            }
        }
        if (array_key_exists('opening_hours', $data)) {
            [$hours, $hourErrors] = self::openingHours($data['opening_hours']);
            $errors += $hourErrors;
            if ($hourErrors === []) {
                $out['opening_hours'] = $hours;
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
            $value = $row->get($field);
            $out[$field] = match (true) {
                in_array($field, self::FLAGS, true) => (bool)$value,
                in_array($field, ['latitude', 'longitude'], true) => $value === null ? null : (float)$value,
                default => $value,
            };
        }

        return $out;
    }

    /**
     * Weekly opening hours: {days: {mon: {open: "09:00", close: "18:00"} | null (closed), …}, note}.
     * One open–close range per day (24-hour HH:MM, open before close). Null clears the hours.
     *
     * @param mixed $value Input.
     * @return array{0: array<string, mixed>|null, 1: array<string, list<string>>}
     */
    private static function openingHours(mixed $value): array
    {
        if ($value === null) {
            return [null, []];
        }
        if (!is_array($value) || !is_array($value['days'] ?? null)) {
            return [null, ['opening_hours' => ['Send the opening hours as {days: {...}, note}.']]];
        }
        $errors = [];
        $days = [];
        foreach (self::DAYS as $day) {
            $entry = $value['days'][$day] ?? null;
            if ($entry === null) {
                $days[$day] = null;
                continue;
            }
            $open = is_array($entry) ? ($entry['open'] ?? null) : null;
            $close = is_array($entry) ? ($entry['close'] ?? null) : null;
            $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if (!is_string($open) || !is_string($close) || !preg_match($time, $open) || !preg_match($time, $close)) {
                $errors["opening_hours.{$day}"] = ['Use times like 09:00 and 18:00, or mark the day closed.'];
            } elseif ($open >= $close) {
                $errors["opening_hours.{$day}"] = ['The closing time must be after the opening time.'];
            } else {
                $days[$day] = ['open' => $open, 'close' => $close];
            }
        }
        foreach (array_keys($value['days']) as $key) {
            if (!in_array($key, self::DAYS, true)) {
                $errors['opening_hours'] = ['Unknown day: ' . substr((string)$key, 0, 10) . '.'];
            }
        }
        $note = $value['note'] ?? '';
        if (!is_string($note) || mb_strlen(trim($note)) > 200 || preg_match('/[\x00-\x1F\x7F]/', $note)) {
            $errors['opening_hours.note'] = ['Use at most 200 characters on one line.'];
        }

        return [['days' => $days, 'note' => is_string($note) ? trim($note) : ''], $errors];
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
