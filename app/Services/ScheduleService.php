<?php

namespace App\Services;

use App\Models\SRO\Shard\Schedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ScheduleService
{
    public static function getEventSchedules(): Collection
    {
        $timezone = config('global.timezone', config('app.timezone', 'UTC'));
        $now = Carbon::now($timezone);
        $names = config('widgets.event_schedule.names', []);
        $customEvents = config('widgets.event_schedule.custom', []);

        // DateStart/DateEnd are intentionally ignored: recurring rows can still be
        // active in game with expired placeholder dates (e.g. Medusa ends 2020-12-31).
        $data = Schedule::getSchedules(array_keys($names))->groupBy('ScheduleDefineIdx');

        $result = collect();

        foreach ($data as $ScheduleDefineIdx => $schedules) {
            $best = null;
            $bestSchedule = null;

            foreach ($schedules as $schedule) {
                $occurrence = self::nextOccurrence($schedule, $now);

                if ($occurrence && self::isBetterOccurrence($occurrence, $best)) {
                    $best = $occurrence;
                    $bestSchedule = $schedule;
                }
            }

            if (! $best) {
                continue;
            }

            $result->put($ScheduleDefineIdx, (object) [
                'idx' => $ScheduleDefineIdx,
                'name' => $names[$ScheduleDefineIdx] ?? $bestSchedule->Description,
                'timestamp' => $best->start->timestamp,
                'duration' => $best->duration,
                'status' => $best->active,
                'start' => $best->start,
                'end' => $best->end,
            ]);
        }

        foreach ($customEvents as $idx => $event) {
            if (empty($event['enabled']) || empty($event['days']) || ! isset($event['hour'], $event['min'])) {
                continue;
            }

            $duration = max(0, (int) ($event['duration'] ?? 0));

            // hour and min may be a single value (legacy) or an array of times (e.g. [8, 12, 20])
            $hours = is_array($event['hour']) ? array_values($event['hour']) : [$event['hour']];
            $mins = is_array($event['min']) ? array_values($event['min']) : [$event['min']];
            $days = is_array($event['days']) ? $event['days'] : [$event['days']];

            if (empty($hours) || empty($days)) {
                continue;
            }

            $best = null;

            foreach ($days as $day) {
                $carbonDay = self::dayOfWeek($day);

                if ($carbonDay === null) {
                    continue;
                }

                foreach ($hours as $ti => $hour) {
                    $min = $mins[$ti] ?? $mins[0] ?? 0;

                    $occurrence = self::findOccurrence(
                        $now,
                        7,
                        $duration,
                        static fn (int $offset) => $now->copy()
                            ->startOfWeek(Carbon::SUNDAY)
                            ->addDays($carbonDay)
                            ->setTime((int) $hour, (int) $min, 0)
                            ->addWeeks($offset)
                    );

                    if ($occurrence && self::isBetterOccurrence($occurrence, $best)) {
                        $best = $occurrence;
                    }
                }
            }

            if (! $best) {
                continue;
            }

            $result->put($idx, (object) [
                'idx' => $idx,
                'name' => $event['name'],
                'timestamp' => $best->start->timestamp,
                'duration' => $best->duration,
                'status' => $best->active,
                'start' => $best->start,
                'end' => $best->end,
            ]);
        }

        return $result->sortBy('idx')->values();
    }

    private static function nextOccurrence(object $schedule, Carbon $now): ?object
    {
        $intervalType = (int) $schedule->MainInterval_Type;
        $duration = max(0, (int) $schedule->SubInterval_DurationSecond);
        $hour = (int) $schedule->SubInterval_StartTimeHour;
        $minute = (int) $schedule->SubInterval_StartTimeMinute;
        $second = (int) $schedule->SubInterval_StartTimeSecond;

        // Daily
        if ($intervalType === 1) {
            return self::findOccurrence(
                $now,
                1,
                $duration,
                static fn (int $offset) => $now->copy()
                    ->startOfDay()
                    ->addDays($offset)
                    ->setTime($hour, $minute, $second)
            );
        }

        // Weekly: SubInterval_DayOfWeek uses 1=Sunday ... 7=Saturday
        if ($intervalType === 3) {
            $dayOfWeek = (int) $schedule->SubInterval_DayOfWeek;
            $carbonDay = ($dayOfWeek >= 1 && $dayOfWeek <= 7) ? $dayOfWeek - 1 : 0;

            return self::findOccurrence(
                $now,
                7,
                $duration,
                static fn (int $offset) => $now->copy()
                    ->startOfWeek(Carbon::SUNDAY)
                    ->addDays($carbonDay)
                    ->setTime($hour, $minute, $second)
                    ->addWeeks($offset)
            );
        }

        return null;
    }

    private static function findOccurrence(Carbon $now, int $periodDays, int $durationSeconds, callable $startForOffset): ?object
    {
        $periodSeconds = max(1, $periodDays * 86400);
        $lookBack = max(2, (int) ceil($durationSeconds / $periodSeconds) + 1);
        $active = null;
        $fallback = null;

        for ($offset = -$lookBack; $offset <= 2; $offset++) {
            $start = $startForOffset($offset);
            $end = $start->copy()->addSeconds($durationSeconds);
            $isActive = $now->greaterThanOrEqualTo($start) && $now->lessThan($end);

            if ($isActive) {
                $active = (object) [
                    'start' => $start,
                    'end' => $end,
                    'duration' => $durationSeconds,
                    'active' => true,
                ];

                continue;
            }

            if ($start->greaterThan($now)) {
                $fallback = (object) [
                    'start' => $start,
                    'end' => $end,
                    'duration' => $durationSeconds,
                    'active' => false,
                ];

                break;
            }
        }

        return $active ?? $fallback;
    }

    private static function isBetterOccurrence(object $candidate, ?object $current): bool
    {
        if ($current === null) {
            return true;
        }

        if ($candidate->active !== $current->active) {
            return $candidate->active;
        }

        if ($candidate->active) {
            return $candidate->end->lt($current->end);
        }

        return $candidate->start->lt($current->start);
    }

    private static function dayOfWeek(mixed $day): ?int
    {
        $key = strtolower(trim((string) $day));

        $map = [
            'sunday' => 0, 'sun' => 0,
            'monday' => 1, 'mon' => 1,
            'tuesday' => 2, 'tue' => 2, 'tues' => 2,
            'wednesday' => 3, 'wed' => 3,
            'thursday' => 4, 'thu' => 4, 'thur' => 4, 'thurs' => 4,
            'friday' => 5, 'fri' => 5,
            'saturday' => 6, 'sat' => 6,
        ];

        if (isset($map[$key])) {
            return $map[$key];
        }

        if (is_numeric($day) && (int) $day >= 0 && (int) $day <= 6) {
            return (int) $day;
        }

        return null;
    }
}
