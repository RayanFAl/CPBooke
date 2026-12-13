<?php

namespace App\Modules\Admin\SystemErrors\Services;

use App\Modules\Admin\FlightCalendar\Support\FlightCalendarFillProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class SystemErrorsService
{
    /**
     * @return array{
     *   log_entries: list<array{timestamp: string|null, env: string|null, level: string, message: string}>,
     *   fill_errors: list<array<string, mixed>>,
     *   fill_progress: array<string, mixed>|null,
     *   failed_jobs: list<array{id: int, queue: string, exception: string, failed_at: string|null}>,
     *   meta: array{log_file: string, log_exists: bool, log_size_bytes: int, scanned_bytes: int}
     * }
     */
    public function dashboard(int $logLimit = 80, int $failedJobsLimit = 20): array
    {
        $logLimit = max(10, min(200, $logLimit));
        $failedJobsLimit = max(5, min(50, $failedJobsLimit));

        $fillProgress = FlightCalendarFillProgress::get();
        $fillErrors = [];
        if (is_array($fillProgress)) {
            $fillErrors = is_array($fillProgress['recent_errors'] ?? null)
                ? array_values($fillProgress['recent_errors'])
                : [];
        }

        return [
            'log_entries' => $this->recentLogEntries($logLimit),
            'fill_errors' => $fillErrors,
            'fill_progress' => $fillProgress,
            'failed_jobs' => $this->recentFailedJobs($failedJobsLimit),
            'meta' => $this->logMeta(),
        ];
    }

    /**
     * @return list<array{timestamp: string|null, env: string|null, level: string, message: string}>
     */
    private function recentLogEntries(int $limit): array
    {
        $path = storage_path('logs/laravel.log');
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $chunk = $this->readLogTail($path, 700_000);
        if ($chunk === '') {
            return [];
        }

        $pattern = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+(\w+)\.(ERROR|CRITICAL|ALERT|EMERGENCY|WARNING):/m';
        if (preg_match_all($pattern, $chunk, $matches, PREG_OFFSET_CAPTURE) === false || $matches[0] === []) {
            return [];
        }

        $starts = $matches[0];
        $entries = [];
        $count = count($starts);

        for ($i = 0; $i < $count; $i++) {
            $start = (int) $starts[$i][1];
            $end = $i + 1 < $count ? (int) $starts[$i + 1][1] : strlen($chunk);
            $block = trim(substr($chunk, $start, $end - $start));
            $level = strtoupper((string) $matches[3][$i][0]);

            $message = $block;
            if (preg_match('/^\[.*?\]\s+\w+\.\w+:\s*(.*)$/s', $block, $msgMatch) === 1) {
                $message = trim((string) $msgMatch[1]);
            }

            // Keep the first line + a short stack preview for readability in admin UI.
            $lines = preg_split("/\r\n|\n|\r/", $message) ?: [$message];
            $preview = trim(implode("\n", array_slice($lines, 0, 8)));
            if (mb_strlen($preview) > 1200) {
                $preview = mb_substr($preview, 0, 1200).'…';
            }

            $entries[] = [
                'timestamp' => (string) $matches[1][$i][0],
                'env' => (string) $matches[2][$i][0],
                'level' => $level,
                'message' => $this->redactSecrets($preview),
            ];
        }

        return array_values(array_reverse(array_slice($entries, -$limit)));
    }

    /**
     * @return list<array{id: int, queue: string, exception: string, failed_at: string|null}>
     */
    private function recentFailedJobs(int $limit): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return [];
        }

        try {
            $rows = DB::table('failed_jobs')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(['id', 'queue', 'exception', 'failed_at']);
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $exception = (string) ($row->exception ?? '');
            $firstLine = strtok($exception, "\n") ?: $exception;
            if (mb_strlen($firstLine) > 400) {
                $firstLine = mb_substr($firstLine, 0, 400).'…';
            }

            $out[] = [
                'id' => (int) $row->id,
                'queue' => (string) ($row->queue ?? 'default'),
                'exception' => $this->redactSecrets($firstLine),
                'failed_at' => $row->failed_at ? (string) $row->failed_at : null,
            ];
        }

        return $out;
    }

    /**
     * @return array{log_file: string, log_exists: bool, log_size_bytes: int, scanned_bytes: int}
     */
    private function logMeta(): array
    {
        $path = storage_path('logs/laravel.log');
        $exists = is_file($path);
        $size = $exists ? (int) filesize($path) : 0;

        return [
            'log_file' => 'storage/logs/laravel.log',
            'log_exists' => $exists,
            'log_size_bytes' => $size,
            'scanned_bytes' => $exists ? min($size, 700_000) : 0,
        ];
    }

    private function readLogTail(string $path, int $maxBytes): string
    {
        $size = filesize($path);
        if ($size === false || $size <= 0) {
            return '';
        }

        $read = (int) min($size, $maxBytes);
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }

        try {
            if ($size > $read) {
                fseek($handle, -$read, SEEK_END);
            }
            $data = stream_get_contents($handle);

            return is_string($data) ? $data : '';
        } finally {
            fclose($handle);
        }
    }

    private function redactSecrets(string $text): string
    {
        $redacted = preg_replace('/Bearer\s+[A-Za-z0-9\-_\.|]+/i', 'Bearer [REDACTED]', $text) ?? $text;
        $redacted = preg_replace('/(token["\']?\s*[:=]\s*["\']?)[^"\'\s,}]+/i', '$1[REDACTED]', $redacted) ?? $redacted;
        $redacted = preg_replace('/(password["\']?\s*[:=]\s*["\']?)[^"\'\s,}]+/i', '$1[REDACTED]', $redacted) ?? $redacted;

        return $redacted;
    }
}
