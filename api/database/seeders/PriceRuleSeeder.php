<?php

namespace Database\Seeders;

use App\Domain\Pricing\Models\PriceRule;
use Illuminate\Database\Seeder;

class PriceRuleSeeder extends Seeder
{
    public function run(): void
    {
        PriceRule::firstOrCreate(['scope' => 'global', 'scope_id' => null], [
            'margin_percent' => 20,
            'min_margin_amount' => 60,
            'rounding' => 'x.90',
            'priority' => 0,
        ]);
    }
}
