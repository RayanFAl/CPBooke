<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_api_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 10)->index();
            $table->string('path', 500)->index();
            $table->string('route_name', 160)->nullable()->index();
            $table->unsignedSmallInteger('status_code')->nullable()->index();
            $table->unsignedInteger('duration_ms')->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->string('user_agent', 500)->nullable();
            $table->string('correlation_id', 64)->nullable()->index();
            $table->json('request_headers')->nullable();
            $table->json('request_query')->nullable();
            $table->json('request_body')->nullable();
            $table->json('response_body')->nullable();
            $table->boolean('request_truncated')->default(false);
            $table->boolean('response_truncated')->default(false);
            $table->timestamp('occurred_at')->index();
            $table->timestamps();

            $table->index(['user_id', 'occurred_at'], 'user_api_logs_user_occurred_idx');
            $table->index(['status_code', 'occurred_at'], 'user_api_logs_status_occurred_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_api_logs');
    }
};
