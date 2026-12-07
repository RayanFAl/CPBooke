<?php

namespace App\Console\Commands;

use App\Modules\Api\Flights\Services\FlightCalendarHintsService;
use App\Modules\Api\Flights\Services\FlightSearchCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Gentle sequential fill — one route, one day at a time, with delay (no parallel agency load).
 */
class FillFlightCalendarHintsCommand extends Command
{
    protected $signature = 'flights:fill-calendar-hints
        {--origin=MJI : Origin IATA}
        {--destination=TUN : Destination IATA}
        {--month= : YYYY-MM (default: current month)}
        {--cabin=economy : Cabin class}
        {--adults=1 : Adults}
        {--delay=20 : Seconds to sleep between agency days}
        {--skip-existing : Skip days that already have a valid hint}
        {--from-day=1 : First day of month}
        {--to-day= : Last day of month (default: end of month)}';

    protected $description = 'Fill calendar fare hints for one route/month sequentially (low load).';

    public function handle(
        FlightSearchCacheService $searchCache,
        FlightCalendarHintsService $hints,
    ): int {
        $origin = strtoupper(trim((string) $this->option('origin')));
        $destination = strtoupper(trim((string) $this->option('destination')));
        $month = trim((string) ($this->option('month') ?: Carbon::now('Africa/Tripoli')->format('Y-m')));
        $cabin = strtolower(trim((string) $this->option('cabin')));
        $adults = max(1, (int) $this->option('adults'));
        $delay = max(5, (int) $this->option('delay'));
        $skipExisting = (bool) $this->option('skip-existing');

        if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
            $this->error('Invalid --month. Use YYYY-MM.');

            return self::FAILURE;
        }

        try {
            $start = Carbon::createFromFormat('Y-m', $month, 'UTC')->startOfMonth();
        } catch (\Throwable) {
            $this->error('Invalid --month.');

            return self::FAILURE;
        }

        $fromDay = max(1, (int) $this->option('from-day'));
        $toDay = $this->option('to-day');
        $toDay = $toDay !== null && $toDay !== ''
            ? max($fromDay, (int) $toDay)
            : $start->daysInMonth;
        $toDay = min($toDay, $start->daysInMonth);

        $this->info(sprintf(
            'Filling %s→%s %s days %d–%d (delay=%ds, skip-existing=%s, cabin=%s)',
            $origin,
            $destination,
            $month,
            $fromDay,
            $toDay,
            $delay,
            $skipExisting ? 'yes' : 'no',
            $cabin,
        ));

        $ok = 0;
        $skipped = 0;
        $failed = 0;

        for ($day = $fromDay; $day <= $toDay; $day++) {
            $date = sprintf('%s-%02d', $month, $day);

            if ($skipExisting) {
                $existing = $hints->hintsForMonth([
                    'origin' => $origin,
                    'destination' => $destination,
                    'month' => $month,
                    'cabin_class' => $cabin,
                    'adults' => $adults,
                ]);
                $price = $existing['data']['hints'][$date] ?? null;
                if (is_numeric($price)) {
                    $this->line("  skip {$date} (hint={$price})");
                    $skipped++;
                    continue;
                }
            }

            $this->line("  search {$date} …");
            $sw = microtime(true);
            $result = $searchCache->searchCache([
                'origin' => $origin,
                'destination' => $destination,
                'date' => $date,
                'adults' => $adults,
                'children' => 0,
                'infants' => 0,
                'cabin_class' => $cabin,
                'force_refresh' => false,
            ]);
            $ms = (int) ((microtime(true) - $sw) * 1000);

            if (! ($result['ok'] ?? false)) {
                $failed++;
                $this->warn(sprintf(
                    '  fail %s (%dms) %s',
                    $date,
                    $ms,
                    $result['code'] ?? $result['error'] ?? 'error',
                ));
            } else {
                $ok++;
                $offers = $result['data']['offers'] ?? [];
                $min = null;
                foreach (is_array($offers) ? $offers : [] as $card) {
                    $total = $card['display']['price']['total'] ?? null;
                    if (is_numeric($total)) {
                        $v = (float) $total;
                        $min = $min === null ? $v : min($min, $v);
                    }
                }
                $this->info(sprintf(
                    '  ok   %s (%dms) offers=%d min=%s',
                    $date,
                    $ms,
                    is_array($offers) ? count($offers) : 0,
                    $min === null ? '—' : $min,
                ));
            }

            if ($day < $toDay) {
                sleep($delay);
            }
        }

        $check = $hints->hintsForMonth([
            'origin' => $origin,
            'destination' => $destination,
            'month' => $month,
            'cabin_class' => $cabin,
            'adults' => $adults,
        ]);
        $filled = 0;
        foreach (($check['data']['hints'] ?? []) as $value) {
            if (is_numeric($value)) {
                $filled++;
            }
        }

        $this->newLine();
        $this->info("Done. search_ok={$ok} skipped={$skipped} failed={$failed} hints_filled={$filled}/{$start->daysInMonth}");

        return $failed > 0 && $ok === 0 ? self::FAILURE : self::SUCCESS;
    }
}
