<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        Schema::table('system_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('system_settings', 'hotel_provider_base_url')) {
                $table->string('hotel_provider_base_url')->nullable()->after('whatsapp_token');
            }
            if (! Schema::hasColumn('system_settings', 'hotel_provider_token')) {
                $table->text('hotel_provider_token')->nullable()->after('hotel_provider_base_url');
            }
        });

        $row = DB::table('system_settings')->orderBy('id')->first();
        if ($row === null) {
            return;
        }

        $updates = [];

        if (blank($row->hotel_provider_base_url ?? null)) {
            $endpoint = trim((string) config('provider_api.base_url', ''));
            if ($endpoint !== '') {
                $updates['hotel_provider_base_url'] = rtrim($endpoint, '/');
            }
        }

        if (blank($row->hotel_provider_token ?? null)) {
            $token = trim((string) config('provider_api.access_token', ''));
            if ($token !== '') {
                $updates['hotel_provider_token'] = $token;
            }
        }

        if ($updates !== []) {
            DB::table('system_settings')->where('id', $row->id)->update($updates);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('system_settings')) {
            return;
        }

        Schema::table('system_settings', function (Blueprint $table): void {
            foreach (['hotel_provider_token', 'hotel_provider_base_url'] as $column) {
                if (Schema::hasColumn('system_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
