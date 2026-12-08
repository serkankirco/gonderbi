<?php

namespace App\Domain\Pricing\Jobs;

use App\Domain\Catalog\Services\VariantRecalculator;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Fiyat kuralı değişince teklifli tüm varyantların fiyatını yeniden hesaplar.
 * ShouldBeUnique: arka arkaya 5 kural kaydedilse de kuyrukta tek iş bekler.
 */
class RecalculatePrices implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->onConnection(config('import.queue_connection'))->onQueue(config('import.queue'));
    }

    public function handle(VariantRecalculator $recalculator): void
    {
        $changed = 0;
        $total = 0;

        SupplierOffer::query()
            ->whereNotNull('variant_id')
            ->select('variant_id')
            ->distinct()
            ->orderBy('variant_id')
            ->chunk(2000, function ($rows) use ($recalculator, &$changed, &$total) {
                $ids = $rows->pluck('variant_id');
                $total += $ids->count();
                $changed += $recalculator->recalculate($ids);
            });

        Log::info("Fiyat yeniden hesaplama: {$total} varyant, {$changed} değişti");
    }
}
