<?php

namespace App\Modules\Admin\FlightCalendar\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FlightCalendarQueueWorker
{
    public const STATUS_KEY = 'admin.flight_calendar.queue_worker_status';

    public const LOCK_KEY = 'admin.flight_calendar.queue_worker_lock';

    /**
     * Each day job may spend ~90s waiting on agency search+results.
     * Slice must be long enough to finish at least one job per drain.
     */
    public const SLICE_SECONDS = 100;

    /**
     * @return array{connection: string, pending: int, worker: array<string, mixed>|null, worker_hint: string}
     */
    public static function snapshot(): array
    {
        $worker = Cache::get(self::STATUS_KEY);

        return [
            'connection' => (string) config('queue.default'),
            'pending' => self::pendingJobs(),
            'worker' => is_array($worker) ? $worker : null,
            'worker_hint' => 'Keep the calendar page open — it drains the queue automatically.',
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
     * Process pending jobs in-process (no exec/popen — works on hosts that disable shell).
     *
     * @return array{started: bool, message: string, pending: int}
     */
    public static function kick(int $maxTimeSeconds = self::SLICE_SECONDS, bool $force = false): array
    {
        $pending = self::pendingJobs();
        if ($pending === 0) {
            return [
                'started' => false,
                'message' => 'Queue is empty — nothing to run.',
                'pending' => 0,
            ];
        }

        // Short lock so concurrent admin polls do not stack multiple workers.
        if (! $force && ! Cache::add(self::LOCK_KEY, true, now()->addSeconds(self::SLICE_SECONDS + 5))) {
            Cache::put(self::STATUS_KEY, [
                'status' => 'already_running',
                'message' => 'Queue drain already in progress.',
                'pending' => $pending,
                'started_at' => now()->toIso8601String(),
            ], now()->addHours(2));

            return [
                'started' => false,
                'message' => 'Still working — keep this page open.',
                'pending' => $pending,
            ];
        }

        if ($force) {
            Cache::put(self::LOCK_KEY, true, now()->addSeconds(self::SLICE_SECONDS + 5));
        }

        $slice = max(10, min(self::SLICE_SECONDS, $maxTimeSeconds));
        @set_time_limit($slice + 30);

        try {
            Artisan::call('queue:work', [
                '--stop-when-empty' => true,
                '--max-time' => $slice,
                '--sleep' => 0,
                '--tries' => 1,
                '--memory' => 256,
            ]);
        } catch (\Throwable $e) {
            Cache::forget(self::LOCK_KEY);

            return [
                'started' => false,
                'message' => 'Could not process queue: '.$e->getMessage(),
                'pending' => self::pendingJobs(),
            ];
        }

        Cache::forget(self::LOCK_KEY);

        $left = self::pendingJobs();
        $message = $left > 0
            ? "Working… {$left} day job(s) left. Keep this page open."
            : 'Queue finished.';

        Cache::put(self::STATUS_KEY, [
            'status' => $left > 0 ? 'draining' : 'done',
            'message' => $message,
            'pending' => $left,
            'max_time' => $slice,
            'started_at' => now()->toIso8601String(),
        ], now()->addHours(2));

        return [
            'started' => true,
            'message' => $message,
            'pending' => $left,
        ];
    }
}
