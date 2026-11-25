<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('travel_search_intents')) {
            return;
        }

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            if (! Schema::hasColumn('travel_search_intents', 'product_type')) {
                $table->string('product_type', 32)->default('flight')->after('user_id');
            }

            if (! Schema::hasColumn('travel_search_intents', 'criteria_json')) {
                $table->json('criteria_json')->nullable()->after('currency');
            }
        });

        DB::table('travel_search_intents')
            ->where(function ($query): void {
                $query->whereNull('product_type')->orWhere('product_type', '');
            })
            ->update(['product_type' => 'flight']);

        $this->dropLegacyUnique();

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            $sm = Schema::getConnection()->getSchemaBuilder();
            $indexes = $sm->getIndexes('travel_search_intents');
            $hasNewUnique = collect($indexes)->contains(
                fn (array $index): bool => ($index['name'] ?? '') === 'travel_search_intents_user_product_route_unique'
            );

            if (! $hasNewUnique) {
                $table->unique(
                    ['user_id', 'product_type', 'route_key'],
                    'travel_search_intents_user_product_route_unique'
                );
            }

            $hasProductIndex = collect($indexes)->contains(
                fn (array $index): bool => ($index['name'] ?? '') === 'travel_search_intents_product_searched_index'
            );

            if (! $hasProductIndex) {
                $table->index(
                    ['product_type', 'last_searched_at'],
                    'travel_search_intents_product_searched_index'
                );
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('travel_search_intents')) {
            return;
        }

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            try {
                $table->dropUnique('travel_search_intents_user_product_route_unique');
            } catch (\Throwable) {
            }

            try {
                $table->dropIndex('travel_search_intents_product_searched_index');
            } catch (\Throwable) {
            }
        });

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            $table->unique(['user_id', 'route_key']);
        });

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            if (Schema::hasColumn('travel_search_intents', 'criteria_json')) {
                $table->dropColumn('criteria_json');
            }

            if (Schema::hasColumn('travel_search_intents', 'product_type')) {
                $table->dropColumn('product_type');
            }
        });
    }

    private function dropLegacyUnique(): void
    {
        $sm = Schema::getConnection()->getSchemaBuilder();
        $indexes = $sm->getIndexes('travel_search_intents');

        foreach ($indexes as $index) {
            $columns = $index['columns'] ?? [];
            $isLegacy = ($index['unique'] ?? false)
                && $columns === ['user_id', 'route_key'];

            if (! $isLegacy) {
                continue;
            }

            Schema::table('travel_search_intents', function (Blueprint $table) use ($index): void {
                $table->dropUnique($index['name']);
            });
        }
    }
};
