<?php

namespace App\Console\Commands;

use App\Domain\Supply\Jobs\ReapplyAttributeMaps;
use App\Domain\Supply\Models\AttributeMap;
use App\Domain\Supply\Models\Supplier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class NormalizeOptionsCommand extends Command
{
    protected $signature = 'catalog:normalize-options {--supplier= : Sadece bu tedarikçi}';

    protected $description = 'Varyant seçeneklerini (renk, beden) temizler; görülen değerleri özellik eşleştirme ekranına toplar.';

    public function handle(): int
    {
        $suppliers = Supplier::when($this->option('supplier'), fn ($q, $id) => $q->whereKey($id))->pluck('id');

        foreach ($suppliers as $id) {
            // Ham değerlerden eşleme satırları (ilk kurulum; sonrasında import kendisi ekler)
            $pairs = DB::table('supplier_offers', 'so')
                ->crossJoin(DB::raw('jsonb_each_text(so.source_options) as o(k, v)'))
                ->where('so.supplier_id', $id)->whereNotNull('so.source_options')
                ->whereRaw("jsonb_typeof(so.source_options) = 'object'")
                ->distinct()->get(['o.k', 'o.v']);

            AttributeMap::insertOrIgnore($pairs->filter(fn ($p) => trim($p->v) !== '')->map(fn ($p) => [
                'supplier_id' => $id, 'source_key' => $p->k, 'source_value' => mb_substr(trim($p->v), 0, 255),
                'target_key' => $p->k, 'created_at' => now(), 'updated_at' => now(),
            ])->values()->all());

            ReapplyAttributeMaps::dispatchSync($id);
            $this->info("Tedarikçi #{$id}: {$pairs->count()} değer, varyantlar güncellendi.");
        }

        return self::SUCCESS;
    }
}
