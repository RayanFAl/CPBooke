<?php

namespace App\Modules\Admin\FlightCalendar\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FlightCalendarFillProgress
{
    public const CACHE_KEY = 'admin.flight_calendar.fill_progress';

    /**
     * @return array<string, mixed>|null
     */
    public static function get(): ?array
    {
        $data = Cache::get(self::CACHE_KEY);

        return is_array($data) ? $data : null;
    }

    /**
     * @param  list<string>  $dates
     */
    public static function start(
        string $origin,
        string $destination,
        string $month,
        int $queued,
        int $skipped,
        array $dates = [],
    ): void {
        Cache::put(self::CACHE_KEY, [
            'status' => $queued > 0 ? 'queued' : 'done',
            'origin' => $origin,
            'destination' => $destination,
            'month' => $month,
            'queued' => $queued,
            'skipped' => $skipped,
            'done' => 0,
            'failed' => 0,
            'current_date' => null,
            'dates' => array_values($dates),
            'known_total' => true,
            'recent_errors' => [],
            'last_error' => null,
            'message' => $queued > 0
                ? "Queued {$queued} day search(es)…"
                : 'Nothing to fill.',
            'started_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ], now()->addHours(6));
    }

    public static function markRunning(string $date, array $context = []): void
    {
        self::mutate(function (array &$progress) use ($date, $context): void {
            foreach (['origin', 'destination', 'month'] as $key) {
                if (! empty($context[$key]) && empty($progress[$key])) {
                    $progress[$key] = $context[$key];
                }
            }

            $pending = self::pendingFillJobs();
            $processed = (int) ($progress['done'] ?? 0) + (int) ($progress['failed'] ?? 0);
            $progress['queued'] = max(
                (int) ($progress['queued'] ?? 0),
                $processed + $pending + 1,
            );

            $progress['status'] = 'running';
            $progress['current_date'] = $date;
            $progress['message'] = "Searching {$date}…";
            $progress['updated_at'] = now()->toIso8601String();
        }, createIfMissing: true, context: $context);
    }

    /**
     * @param  array{code?: string|null, error?: string|null}  $error
     */
    public static function markDayResult(string $date, bool $ok, array $context = [], array $error = []): void
    {
        self::mutate(function (array &$progress) use ($date, $ok, $error): void {
            if ($ok) {
                $progress['done'] = (int) ($progress['done'] ?? 0) + 1;
            } else {
                $progress['failed'] = (int) ($progress['failed'] ?? 0) + 1;

                $code = trim((string) ($error['code'] ?? ''));
                $message = trim((string) ($error['error'] ?? ''));
                if ($code === '' && $message === '') {
                    $message = 'Unknown failure';
                }

                $entry = [
                    'date' => $date,
                    'code' => $code !== '' ? $code : 'unknown',
                    'error' => $message !== '' ? $message : 'No details from agency fill.',
                    'at' => now()->toIso8601String(),
                ];

                $progress['last_error'] = $entry;
                $recent = is_array($progress['recent_errors'] ?? null) ? $progress['recent_errors'] : [];
                array_unshift($recent, $entry);
                $progress['recent_errors'] = array_slice($recent, 0, 20);
            }

            $processed = (int) ($progress['done'] ?? 0) + (int) ($progress['failed'] ?? 0);
            $pending = self::pendingFillJobs();

            if (($progress['current_date'] ?? null) === $date) {
                $progress['current_date'] = null;
            }

            if (! ($progress['known_total'] ?? false)) {
                $progress['queued'] = max((int) ($progress['queued'] ?? 0), $processed + $pending);
            }

            $queued = max(1, (int) ($progress['queued'] ?? 0));

            // Queue empty ⇒ finished, even if counters drifted from overlaps/retries.
            if ($pending === 0) {
                $progress['queued'] = max($queued, $processed);
                $progress['status'] = 'done';
                $progress['current_date'] = null;
                $progress['message'] = sprintf(
                    'Finished: %d ok, %d no fare / failed.',
                    (int) ($progress['done'] ?? 0),
                    (int) ($progress['failed'] ?? 0),
                );
            } else {
                $progress['status'] = 'running';
                $progress['message'] = sprintf(
                    'Processed %d/%d days…',
                    $processed,
                    max($queued, $processed + $pending),
                );
                if (! ($progress['known_total'] ?? false)) {
                    $progress['queued'] = max($queued, $processed + $pending);
                }
            }

            $progress['updated_at'] = now()->toIso8601String();
        }, createIfMissing: true, context: $context);
    }

    /**
     * Heal a stuck "running" banner when the jobs table is already empty.
     *
     * @return array<string, mixed>|null
     */
    public static function refreshIfStale(): ?array
    {
        $progress = self::get();
        if ($progress === null) {
            return null;
        }

        if (($progress['status'] ?? '') === 'running' && self::pendingFillJobs() === 0) {
            self::mutate(function (array &$progress): void {
                $processed = (int) ($progress['done'] ?? 0) + (int) ($progress['failed'] ?? 0);
                $progress['queued'] = max((int) ($progress['queued'] ?? 0), $processed);
                $progress['status'] = 'done';
                $progress['current_date'] = null;
                $progress['message'] = sprintf(
                    'Finished: %d ok, %d no fare / failed.',
                    (int) ($progress['done'] ?? 0),
                    (int) ($progress['failed'] ?? 0),
                );
                $progress['updated_at'] = now()->toIso8601String();
            });

            return self::get();
        }

        return $progress;
    }

    private static function pendingFillJobs(): int
    {
        if (! Schema::hasTable('jobs')) {
            return 0;
        }

        try {
            return (int) DB::table('jobs')
                ->where('payload', 'like', '%FillFlightCalendarDayJob%')
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param  callable(array<string, mixed>): void  $callback
     * @param  array<string, mixed>  $context
     */
    private static function mutate(callable $callback, bool $createIfMissing = false, array $context = []): void
    {
        $lock = Cache::lock(self::CACHE_KEY.':lock', 8);

        try {
            $lock->block(5, function () use ($callback, $createIfMissing, $context): void {
                $progress = self::get();
                if ($progress === null) {
                    if (! $createIfMissing) {
                        return;
                    }
                    $progress = [
                        'status' => 'running',
                        'origin' => (string) ($context['origin'] ?? ''),
                        'destination' => (string) ($context['destination'] ?? ''),
                        'month' => (string) ($context['month'] ?? ''),
                        'queued' => max(1, self::pendingFillJobs() + 1),
                        'skipped' => 0,
                        'done' => 0,
                        'failed' => 0,
                        'current_date' => null,
                        'dates' => [],
                        'known_total' => false,
                        'recent_errors' => [],
                        'last_error' => null,
                        'message' => 'Searching…',
                        'started_at' => now()->toIso8601String(),
                        'updated_at' => now()->toIso8601String(),
                    ];
                }

                $callback($progress);
                Cache::put(self::CACHE_KEY, $progress, now()->addHours(6));
            });
        } catch (\Throwable) {
            // Best-effort progress only — never fail the fill job because of UI state.
        }
    }
}
