<?php

namespace App\Support;

use DateTimeZone;
use Illuminate\Support\Facades\Schedule;
use InvalidArgumentException;

/** Registers validated schedule data; never dispatches or executes a command. */
final class RuntimeSchedule
{
    public static function register(array $rows): void
    {
        $seen = [];
        foreach ($rows as $row) {
            if (! is_array($row) || array_diff(array_keys($row), ['command', 'chain'])
                || ! is_string($row['command'] ?? null)
                || ! preg_match('/^[a-z][a-z0-9-]*:[a-z][a-z0-9-]*$/D', $row['command'])
                || isset($seen[$row['command']]) || ! is_array($row['chain'] ?? null)
                || ! array_is_list($row['chain']) || $row['chain'] === []) {
                throw new InvalidArgumentException('Invalid or duplicate runtime schedule');
            }
            $seen[$row['command']] = true;
            $cadence = 0;
            foreach ($row['chain'] as $step) {
                if (! is_array($step) || count($step) !== 2 || array_diff(array_keys($step), ['method', 'args'])
                    || ! is_string($step['method']) || ! is_array($step['args']) || ! array_is_list($step['args'])) {
                    throw new InvalidArgumentException('Invalid schedule operation');
                }
                $method = $step['method'];
                $args = $step['args'];
                $valid = match ($method) {
                    'everyMinute', 'everyFiveMinutes', 'everyFifteenMinutes', 'hourly' => $args === [],
                    'onOneServer', 'runInBackground' => $args === [],
                    'hourlyAt' => count($args) === 1 && is_int($args[0]) && $args[0] >= 0 && $args[0] <= 59,
                    'dailyAt' => count($args) === 1 && self::time($args[0]),
                    'weeklyOn' => count($args) === 2 && is_int($args[0]) && $args[0] >= 0 && $args[0] <= 6 && self::time($args[1]),
                    'between' => count($args) === 2 && self::time($args[0]) && self::time($args[1]),
                    'timezone' => count($args) === 1 && is_string($args[0]) && in_array($args[0], DateTimeZone::listIdentifiers(), true),
                    'withoutOverlapping' => $args === [] || count($args) === 1 && is_int($args[0]) && $args[0] > 0 && $args[0] <= 1440,
                    'appendOutputTo' => count($args) === 1 && is_string($args[0]) && preg_match('#^logs/[a-z0-9-]+\.log$#D', $args[0]),
                    default => false,
                };
                if (! $valid) {
                    throw new InvalidArgumentException('Unapproved schedule operation: '.$method);
                }
                $cadence += in_array($method, ['everyMinute', 'everyFiveMinutes', 'everyFifteenMinutes', 'hourly', 'hourlyAt', 'dailyAt', 'weeklyOn'], true) ? 1 : 0;
            }
            if ($cadence !== 1) {
                throw new InvalidArgumentException('Each schedule requires exactly one cadence');
            }
        }

        // Validate the complete document before creating any scheduled event.
        foreach ($rows as $row) {
            $event = Schedule::command($row['command']);
            foreach ($row['chain'] as $step) {
                $args = $step['method'] === 'appendOutputTo' ? [storage_path($step['args'][0])] : $step['args'];
                $event->{$step['method']}(...$args);
            }
        }
    }

    private static function time(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $value) === 1;
    }
}
