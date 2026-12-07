<?php

namespace App\Modules\Admin\DebugLogs\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TEMPORARY debug page — remove after review.
 */
class DebugLogsController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = $request->query('tab', 'api_traffic');
        $perPage = 50;

        $tables = [
            'api_traffic' => 'user_api_logs',
            'provider_logs' => 'provider_api_logs',
            'provider_events' => 'provider_api_events',
            'app_events' => 'application_events',
            'health_checks' => 'system_health_checks',
            'audit' => 'audit_logs',
            'cache' => 'cache',
        ];

        $data = [];
        foreach ($tables as $key => $table) {
            $data[$key] = [
                'exists' => Schema::hasTable($table),
                'count' => Schema::hasTable($table) ? DB::table($table)->count() : 0,
            ];
        }

        $rows = [];
        $tableName = $tables[$tab] ?? null;
        if ($tableName && Schema::hasTable($tableName)) {
            if ($tab === 'cache') {
                $rows = DB::table($tableName)
                    ->orderByDesc('expiration')
                    ->limit($perPage)
                    ->get()
                    ->map(function ($row) {
                        $value = @unserialize($row->value ?? '');
                        return [
                            'key' => $row->key,
                            'expiration' => date('Y-m-d H:i:s', (int) $row->expiration),
                            'expired' => time() > (int) $row->expiration,
                            'value_type' => is_array($value) ? 'array('.count($value).' keys)' : gettype($value),
                            'value_preview' => is_array($value)
                                ? json_encode(array_map(
                                    fn ($v) => is_array($v) ? '[array:'.count($v).']' : (is_string($v) && strlen($v) > 100 ? substr($v, 0, 100).'…' : $v),
                                    array_slice($value, 0, 8, true),
                                ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
                                : mb_substr(is_string($row->value) ? $row->value : '', 0, 200),
                        ];
                    })
                    ->all();
            } else {
                $orderCol = Schema::hasColumn($tableName, 'occurred_at') ? 'occurred_at'
                    : (Schema::hasColumn($tableName, 'created_at') ? 'created_at' : 'id');

                $rows = DB::table($tableName)
                    ->orderByDesc($orderCol)
                    ->limit($perPage)
                    ->get()
                    ->map(fn ($row) => $this->sanitizeRow((array) $row))
                    ->all();
            }
        }

        return Inertia::render('admin/debug-logs/pages/Index', [
            'tab' => $tab,
            'tables' => $data,
            'rows' => $rows,
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function sanitizeRow(array $row): array
    {
        foreach ($row as $key => $value) {
            if (is_string($value) && strlen($value) > 2000) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $row[$key] = json_encode(
                        $decoded,
                        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT,
                    );
                    if (strlen($row[$key]) > 3000) {
                        $row[$key] = mb_substr($row[$key], 0, 3000).'… [truncated]';
                    }
                } else {
                    $row[$key] = mb_substr($value, 0, 2000).'… [truncated]';
                }
            }

            // JSON cast columns stored as array
            if (is_array($value)) {
                $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                $row[$key] = strlen($encoded) > 3000
                    ? mb_substr($encoded, 0, 3000).'… [truncated]'
                    : $encoded;
            }
        }

        return $row;
    }
}
