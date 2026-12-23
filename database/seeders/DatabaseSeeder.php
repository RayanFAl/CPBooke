<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            AdminUserSeeder::class,
            SystemSettingsSeeder::class,
            ExchangeRateSeeder::class,
            ProviderSeeder::class,
            HomeContentSeeder::class,
            MobileCatalogSeeder::class,
            ContentPageSeeder::class,
            NotificationTemplateSeeder::class,
            DemoOrdersSeeder::class,
        ]);
    }
}
