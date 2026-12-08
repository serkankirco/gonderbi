<?php

namespace App\Domain\Supply\Jobs;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Supply\Ai\CategorySuggester;
use App\Domain\Supply\Models\CategoryMap;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Eşleşme bekleyen tedarikçi kategorileri için AI önerisi üretir.
 * Her iş tek parti (BATCH) işler ve kalan varsa kendini yeniden kuyruğa atar → horizon timeout'una takılmaz.
 * Öneri sadece öneridir; kategoriye yazılması admin onayı ister.
 */
class SuggestCategoryMaps implements ShouldQueue
{
    use Queueable;

    public const BATCH = 40;

    private const SAMPLES = 5;

    private const LOCK = 'category-maps:suggest';

    public int $timeout = 600;

    public int $tries = 1;

    public string $since;

    /** @param  bool  $redo  daha önce önerilmiş olanları da yeniden öner */
    public function __construct(public ?int $supplierId = null, public bool $redo = false, ?string $since = null)
    {
        $this->since = $since ?? now()->toIso8601String();
        $this->onConnection(config('import.queue_connection'))->onQueue(config('import.queue'));
    }

    public static function pendingQuery(?int $supplierId = null, bool $redo = false, ?Carbon $since = null)
    {
        return CategoryMap::query()
            ->pending()
            ->when($supplierId, fn ($q) => $q->where('supplier_id', $supplierId))
            ->where(fn ($q) => $q->whereNull('suggested_at')
                ->when($redo, fn ($q) => $q->orWhere('suggested_at', '<', $since ?? now())));
    }

    public function handle(CategorySuggester $suggester): void
    {
        $more = $this->handleBatch($suggester);

        if ($more === null) {
            Log::info('category-suggest: başka bir iş çalışıyor, atlandı');

            return;
        }
        if ($more) {
            static::dispatch($this->supplierId, $this->redo, $this->since);
        }
    }

    /** Tek parti, yeniden kuyruğa atmadan (komut satırı). @return bool|null kalan var mı; null = kilit meşgul */
    public function handleBatch(CategorySuggester $suggester): ?bool
    {
        return Cache::lock(self::LOCK, $this->timeout)->get(fn () => $this->batch($suggester));
    }

    /** @return bool kalan var mı */
    private function batch(CategorySuggester $suggester): bool
    {
        $maps = self::pendingQuery($this->supplierId, $this->redo, Carbon::parse($this->since))
            ->orderBy('id')->limit(self::BATCH)->get();

        if ($maps->isEmpty()) {
            return false;
        }

        $items = $maps->map(fn (CategoryMap $m) => [
            'id' => $m->id,
            'path' => $m->source_path,
            'samples' => $this->samples($m->id),
        ])->all();

        $proposed = CategoryMap::whereNotNull('suggested_path')->distinct()->orderBy('suggested_path')
            ->limit(400)->pluck('suggested_path')->all();

        $suggestions = collect($suggester->suggest($items, Category::breadcrumbOptions(), $proposed))->keyBy('mapId');

        DB::transaction(function () use ($maps, $suggestions) {
            foreach ($maps as $map) {
                $s = $suggestions->get($map->id);
                // Önerisiz kalan da işaretlenir; aynı kayıt sonsuza dek tekrar sorulmaz
                $map->forceFill([
                    'suggested_category_id' => $s?->categoryId,
                    'suggested_path' => $s?->newPath,
                    'suggestion_confidence' => $s?->confidence,
                    'suggestion_reason' => $s?->reason,
                    'suggested_at' => now(),
                ])->save();
            }
        });

        Log::info('category-suggest: parti tamam', ['maps' => $maps->count(), 'suggested' => $suggestions->count()]);

        return self::pendingQuery($this->supplierId, $this->redo, Carbon::parse($this->since))->exists();
    }

    /** @return list<string> bu tedarikçi kategorisinden gelen örnek ürün başlıkları */
    private function samples(int $mapId): array
    {
        return Product::query()
            ->whereIn('id', fn ($q) => $q->select('pv.product_id')->from('product_variants as pv')
                ->join('supplier_offers as so', 'so.variant_id', '=', 'pv.id')
                ->where('so.category_map_id', $mapId))
            ->limit(self::SAMPLES)
            ->pluck('title')
            ->all();
    }
}
