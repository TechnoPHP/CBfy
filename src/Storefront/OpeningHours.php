<?php
declare(strict_types=1);

namespace App\Storefront;

use App\Settings\AddressService;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Opening hours of a location (Phase 05 Addendum A): whether it is open right now in the store's
 * time zone (Phase 04 regional setting), and the week for display.
 */
final class OpeningHours
{
    public const DAY_NAMES = [
        'mon' => 'Monday',
        'tue' => 'Tuesday',
        'wed' => 'Wednesday',
        'thu' => 'Thursday',
        'fri' => 'Friday',
        'sat' => 'Saturday',
        'sun' => 'Sunday',
    ];

    /**
     * @param array<string, mixed>|null $hours {days: {mon: {open, close}|null, …}, note}
     * @param string $timezone Store time zone.
     * @param \DateTimeImmutable|null $now Now (tests).
     * @return array{open_now: bool|null, today: string, week: list<array{day: string, name: string, hours: string|null}>, note: string}
     *   open_now is null when no hours are set.
     */
    public static function status(?array $hours, string $timezone, ?DateTimeImmutable $now = null): array
    {
        try {
            $zone = new DateTimeZone($timezone);
        } catch (Throwable) {
            $zone = new DateTimeZone('UTC');
        }
        $local = ($now ?? new DateTimeImmutable())->setTimezone($zone);
        $today = strtolower($local->format('D'));
        $days = is_array($hours['days'] ?? null) ? $hours['days'] : null;
        $week = [];
        foreach (AddressService::DAYS as $day) {
            $entry = $days[$day] ?? null;
            $week[] = [
                'day' => $day,
                'name' => self::DAY_NAMES[$day],
                'hours' => is_array($entry) ? $entry['open'] . '–' . $entry['close'] : null,
            ];
        }
        $openNow = null;
        if ($days !== null) {
            $entry = $days[$today] ?? null;
            $time = $local->format('H:i');
            $openNow = is_array($entry) && $time >= $entry['open'] && $time < $entry['close'];
        }

        return [
            'open_now' => $openNow,
            'today' => $today,
            'week' => $week,
            'note' => is_string($hours['note'] ?? null) ? $hours['note'] : '',
        ];
    }
}
