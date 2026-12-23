<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_passengers', function (Blueprint $table): void {
            $table->boolean('is_self')->default(false)->after('is_default');
            $table->foreignId('linked_user_id')->nullable()->after('is_self')->constrained('users')->nullOnDelete();
            $table->foreignId('pending_linked_user_id')->nullable()->after('linked_user_id')->constrained('users')->nullOnDelete();
            $table->string('invite_status', 20)->nullable()->after('pending_linked_user_id');
            $table->string('invite_token', 64)->nullable()->unique()->after('invite_status');
            $table->string('invite_phone_hash', 64)->nullable()->after('invite_token');
            $table->timestamp('invite_expires_at')->nullable()->after('invite_phone_hash');

            $table->index(['user_id', 'is_self']);
            $table->index(['linked_user_id']);
            $table->index(['invite_phone_hash', 'invite_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('saved_passengers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('linked_user_id');
            $table->dropConstrainedForeignId('pending_linked_user_id');
            $table->dropUnique(['invite_token']);
            $table->dropIndex(['user_id', 'is_self']);
            $table->dropIndex(['linked_user_id']);
            $table->dropIndex(['invite_phone_hash', 'invite_expires_at']);
            $table->dropColumn([
                'is_self',
                'invite_status',
                'invite_token',
                'invite_phone_hash',
                'invite_expires_at',
            ]);
        });
    }
};
