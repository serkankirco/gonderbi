<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\VariantRecalculator;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Console\Command;

/**
 * Aktif görünen ama satılabilir teklifi kalmamış varyantları (bayat veri, §5.4) kapatır.
 */
class RecalculateStaleVariantsCommand extends Command
{
    protected $signature = 'catalog:recalculate-stale';

    protected $description = 'Satılabilir teklifi kalmayan aktif varyantları yeniden hesapla';

    public function handle(VariantRecalculator $recalculator): int
    {
        $sellable = SupplierOffer::sellable()->select('variant_id')->whereNotNull('variant_id');
        $ids = ProductVariant::where('is_active', true)->whereNotIn('id', $sellable)->pluck('id');

        $changed = $recalculator->recalculate($ids);
        $this->info("{$ids->count()} aday, {$changed} varyant güncellendi.");

        return self::SUCCESS;
    }
}
