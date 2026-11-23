<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            CategorySeeder::class,
            PriceRuleSeeder::class,
        ]);

        // Prod'da demo veri ve sabit şifreli admin yok: `php artisan app:create-admin` kullan
        if (app()->isProduction()) {
            return;
        }

        $this->call(DemoSupplierSeeder::class);

        $admin = User::firstOrCreate(
            ['email' => 'admin@gonderbi.test'],
            ['name' => 'Admin', 'password' => bcrypt('password')],
        );
        $admin->assignRole('admin');
    }
}
