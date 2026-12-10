<?php

namespace App\Console\Commands;

use App\Domain\Supply\Models\Supplier;
use App\Domain\Supply\Services\CategoryMapService;
use Illuminate\Console\Command;

class AdoptCategoriesCommand extends Command
{
    protected $signature = 'catalog:adopt-categories
        {--supplier= : Sadece bu tedarikçi id}
        {--auto : Bundan sonra gelen yeni kategoriler de otomatik açılsın}';

    protected $description = 'Eşlenmemiş tedarikçi kategorilerini aynı hiyerarşiyle bizim kategori ağacına açar ve eşler.';

    public function handle(CategoryMapService $service): int
    {
        $supplierId = $this->option('supplier') ? (int) $this->option('supplier') : null;

        if ($this->option('auto')) {
            $n = Supplier::when($supplierId, fn ($q) => $q->whereKey($supplierId))->update(['adopt_categories' => true]);
            $this->info("{$n} tedarikçide otomatik kategori açma etkin.");
        }

        $r = $service->adoptAll($supplierId, null);
        $this->info("{$r['maps']} kategori aktarıldı, {$r['products']} ürünün kategorisi güncellendi.");

        return self::SUCCESS;
    }
}
