<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_api_logs', function (Blueprint $table): void {
            $table->index(['provider_id', 'occurred_at'], 'provider_api_logs_provider_occurred_idx');
        });
    }

    public function down(): void
    {
        Schema::table('provider_api_logs', function (Blueprint $table): void {
            $table->dropIndex('provider_api_logs_provider_occurred_idx');
        });
    }
};
