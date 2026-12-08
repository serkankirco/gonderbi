<?php

namespace App\Domain\Supply\Jobs;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Import\Services\OfferUpserter;
use App\Domain\Supply\Models\SupplierOffer;
use App\Domain\Supply\Services\OptionNormalizer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/** Özellik eşlemesi değişince tedarikçinin varyant seçeneklerini ham değerden yeniden yazar. */
class ReapplyAttributeMaps implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public int $uniqueFor = 600;

    public function __construct(public int $supplierId)
    {
        $this->onConnection(config('import.queue_connection'))->onQueue(config('import.queue'));
    }

    public function uniqueId(): string
    {
        return (string) $this->supplierId;
    }

    public function handle(): void
    {
        $normalizer = OptionNormalizer::forSupplier($this->supplierId);
        $changed = 0;

        SupplierOffer::where('supplier_id', $this->supplierId)
            ->whereNotNull('variant_id')->whereNotNull('source_options')
            ->select(['id', 'variant_id', 'source_options'])
            ->chunkById(1000, function ($offers) use ($normalizer, &$changed) {
                $variants = ProductVariant::whereIn('id', $offers->pluck('variant_id'))->get(['id', 'options'])->keyBy('id');
                foreach ($offers as $offer) {
                    $variant = $variants->get($offer->variant_id);
                    $options = $normalizer->normalize($offer->source_options ?? []);
                    if ($variant && $options !== [] && ! OfferUpserter::sameOptions($variant->options ?? [], $options)) {
                        $variant->update(['options' => (object) $options]);
                        $changed++;
                    }
                }
            });

        Log::info('attribute-maps: yeniden uygulandı', ['supplier' => $this->supplierId, 'variants' => $changed]);
    }
}
