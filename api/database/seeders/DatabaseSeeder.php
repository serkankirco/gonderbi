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
            DemoSupplierSeeder::class,
            PriceRuleSeeder::class,
        ]);

        $admin = User::firstOrCreate(
            ['email' => 'admin@gonderbi.test'],
            ['name' => 'Admin', 'password' => bcrypt('password')],
        );
        $admin->assignRole('admin');
    }
}
