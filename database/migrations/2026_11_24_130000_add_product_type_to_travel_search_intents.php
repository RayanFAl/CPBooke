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

        $this->replaceUniqueIndex(
            legacyColumns: ['user_id', 'route_key'],
            newColumns: ['user_id', 'product_type', 'route_key'],
            newIndexName: 'travel_search_intents_user_product_route_unique',
        );

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            $sm = Schema::getConnection()->getSchemaBuilder();
            $indexes = $sm->getIndexes('travel_search_intents');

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
                $table->dropIndex('travel_search_intents_product_searched_index');
            } catch (\Throwable) {
            }
        });

        $this->replaceUniqueIndex(
            legacyColumns: ['user_id', 'product_type', 'route_key'],
            newColumns: ['user_id', 'route_key'],
            newIndexName: 'travel_search_intents_user_id_route_key_unique',
        );

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            if (Schema::hasColumn('travel_search_intents', 'criteria_json')) {
                $table->dropColumn('criteria_json');
            }

            if (Schema::hasColumn('travel_search_intents', 'product_type')) {
                $table->dropColumn('product_type');
            }
        });
    }

    /**
     * MySQL may use a composite unique on (user_id, ...) as the supporting index
     * for the user_id foreign key. Dropping that unique without releasing the FK
     * fails with error 1553, so drop/recreate the FK around the index swap.
     */
    private function replaceUniqueIndex(array $legacyColumns, array $newColumns, string $newIndexName): void
    {
        $sm = Schema::getConnection()->getSchemaBuilder();
        $indexes = $sm->getIndexes('travel_search_intents');

        $hasNewUnique = collect($indexes)->contains(
            fn (array $index): bool => ($index['name'] ?? '') === $newIndexName
        );

        $legacyIndexName = null;
        foreach ($indexes as $index) {
            $columns = $index['columns'] ?? [];
            if (($index['unique'] ?? false) && $columns === $legacyColumns) {
                $legacyIndexName = $index['name'];
                break;
            }
        }

        if ($hasNewUnique && $legacyIndexName === null) {
            return;
        }

        $foreignKeyName = $this->userForeignKeyName();

        Schema::table('travel_search_intents', function (Blueprint $table) use ($foreignKeyName): void {
            if ($foreignKeyName) {
                $table->dropForeign($foreignKeyName);
            }
        });

        if ($legacyIndexName !== null) {
            Schema::table('travel_search_intents', function (Blueprint $table) use ($legacyIndexName): void {
                $table->dropUnique($legacyIndexName);
            });
        }

        if (! $hasNewUnique) {
            Schema::table('travel_search_intents', function (Blueprint $table) use ($newColumns, $newIndexName): void {
                $table->unique($newColumns, $newIndexName);
            });
        }

        Schema::table('travel_search_intents', function (Blueprint $table): void {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    private function userForeignKeyName(): ?string
    {
        $foreignKeys = Schema::getConnection()
            ->getSchemaBuilder()
            ->getForeignKeys('travel_search_intents');

        foreach ($foreignKeys as $foreignKey) {
            $columns = $foreignKey['columns'] ?? [];
            if ($columns === ['user_id']) {
                return $foreignKey['name'] ?? null;
            }
        }

        return null;
    }
};
