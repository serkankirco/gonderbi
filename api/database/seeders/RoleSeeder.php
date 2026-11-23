<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public const ROLES = ['admin', 'operasyon', 'icerik'];

    public function run(): void
    {
        foreach (self::ROLES as $name) {
            Role::findOrCreate($name, 'web');
        }
    }
}
