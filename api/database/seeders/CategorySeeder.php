<?php

namespace Database\Seeders;

use App\Domain\Catalog\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    private const TREE = [
        'Elektronik' => [
            'Telefon Aksesuarları' => ['Kılıf', 'Şarj Aleti', 'Kablo', 'Ekran Koruyucu', 'Powerbank'],
            'Bilgisayar Aksesuarları' => ['Mouse', 'Klavye', 'USB Hub'],
            'Ses' => ['Kulaklık', 'Bluetooth Hoparlör'],
        ],
        'Ev & Yaşam' => [
            'Mutfak' => ['Saklama Kabı', 'Mutfak Gereçleri'],
            'Düzenleme' => ['Kutu & Sepet', 'Askı'],
            'Aydınlatma' => [],
        ],
        'Giyim' => [
            'Kadın' => ['Tişört', 'Elbise'],
            'Erkek' => ['Tişört', 'Pantolon'],
        ],
    ];

    public function run(): void
    {
        $this->seed(self::TREE, null);
    }

    private function seed(array $nodes, ?Category $parent): void
    {
        $pos = 0;
        foreach ($nodes as $key => $value) {
            [$name, $children] = is_array($value) ? [$key, $value] : [$value, []];

            $cat = Category::firstOrCreate(
                ['parent_id' => $parent?->id, 'slug' => \Str::slug($name)],
                ['name' => $name, 'position' => $pos++],
            );

            $this->seed($children, $cat);
        }
    }
}
