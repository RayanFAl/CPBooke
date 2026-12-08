<?php

namespace App\Modules\Admin\FlightCalendar\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FlightCalendarQueueWorker
{
    public const STATUS_KEY = 'admin.flight_calendar.queue_worker_status';

    public const LOCK_KEY = 'admin.flight_calendar.queue_worker_lock';

    /**
     * @return array{connection: string, pending: int, worker: array<string, mixed>|null}
     */
    public static function snapshot(): array
    {
        $worker = Cache::get(self::STATUS_KEY);

        return [
            'connection' => (string) config('queue.default'),
            'pending' => self::pendingJobs(),
            'worker' => is_array($worker) ? $worker : null,
            'worker_hint' => 'Use Run queue on this page, or: php artisan queue:work',
        ];
    }

    public static function pendingJobs(): int
    {
        if (! Schema::hasTable('jobs')) {
            return 0;
        }

        try {
            return (int) DB::table('jobs')->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Start a detached queue:work process (Windows / Unix).
     *
     * @return array{started: bool, message: string, pending: int}
     */
    public static function kick(int $maxTimeSeconds = 3600, bool $force = false): array
    {
        $pending = self::pendingJobs();
        if ($pending === 0) {
            return [
                'started' => false,
                'message' => 'Queue is empty — nothing to run.',
                'pending' => 0,
            ];
        }

        if (! $force && ! Cache::add(self::LOCK_KEY, true, now()->addMinutes(2))) {
            Cache::put(self::STATUS_KEY, [
                'status' => 'already_running',
                'message' => 'Queue worker was started recently.',
                'pending' => $pending,
                'started_at' => now()->toIso8601String(),
            ], now()->addHours(2));

            return [
                'started' => false,
                'message' => 'Queue worker already started recently. Progress should continue on this page.',
                'pending' => $pending,
            ];
        }

        if ($force) {
            Cache::put(self::LOCK_KEY, true, now()->addMinutes(2));
        }

        $maxTimeSeconds = max(60, min(7200, $maxTimeSeconds));
        $php = PHP_BINARY;
        $artisan = base_path('artisan');
        $cwd = base_path();

        try {
            if (\PHP_OS_FAMILY === 'Windows') {
                $cmd = 'start /B "" '
                    .self::winQuote($php).' '
                    .self::winQuote($artisan)
                    .' queue:work --stop-when-empty --max-time='.$maxTimeSeconds
                    .' --sleep=1 --tries=1';
                \pclose(\popen('cd /D '.self::winQuote($cwd).' && '.$cmd, 'r'));
            } else {
                $cmd = sprintf(
                    'cd %s && %s %s queue:work --stop-when-empty --max-time=%d --sleep=1 --tries=1 > /dev/null 2>&1 &',
                    \escapeshellarg($cwd),
                    \escapeshellarg($php),
                    \escapeshellarg($artisan),
                    $maxTimeSeconds,
                );
                \exec($cmd);
            }
        } catch (\Throwable $e) {
            Cache::forget(self::LOCK_KEY);

            return [
                'started' => false,
                'message' => 'Could not start queue worker: '.$e->getMessage(),
                'pending' => $pending,
            ];
        }

        Cache::put(self::STATUS_KEY, [
            'status' => 'started',
            'message' => "Queue worker started ({$pending} pending job(s)).",
            'pending' => $pending,
            'max_time' => $maxTimeSeconds,
            'started_at' => now()->toIso8601String(),
        ], now()->addHours(2));

        return [
            'started' => true,
            'message' => "Queue worker started for {$pending} pending job(s).",
            'pending' => $pending,
        ];
    }

    private static function winQuote(string $path): string
    {
        return '"'.str_replace('"', '""', $path).'"';
    }
}
