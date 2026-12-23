<?php

use App\Support\CustomerCodeGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('customer_code', 4)->nullable()->unique()->after('id');
        });

        $used = [];

        DB::table('users')
            ->orderBy('id')
            ->select('id')
            ->each(function (object $user) use (&$used): void {
                do {
                    $code = (string) random_int(CustomerCodeGenerator::MIN, CustomerCodeGenerator::MAX);
                } while (isset($used[$code]));

                $used[$code] = true;

                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['customer_code' => $code]);
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['customer_code']);
            $table->dropColumn('customer_code');
        });
    }
};
