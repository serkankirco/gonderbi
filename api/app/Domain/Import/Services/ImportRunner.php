<?php

namespace App\Domain\Import\Services;

use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Jobs\RunImport;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Supply\Models\SupplierFeed;
use Illuminate\Support\Facades\DB;

class ImportRunner
{
    /** Bu süreden uzun "running" kalan run ölü sayılır */
    public const STALE_AFTER_MINUTES = 120;

    /**
     * Feed başına aynı anda tek run (full ve stok birbirini bozmasın).
     * Zaten çalışan varsa null döner.
     */
    public function start(SupplierFeed $feed, ImportType $type): ?ImportRun
    {
        $run = DB::transaction(function () use ($feed, $type) {
            SupplierFeed::whereKey($feed->id)->lockForUpdate()->first();

            ImportRun::where('supplier_feed_id', $feed->id)
                ->whereIn('status', [ImportStatus::Pending, ImportStatus::Running])
                ->where('created_at', '<', now()->subMinutes(self::STALE_AFTER_MINUTES))
                ->update(['status' => ImportStatus::Failed, 'error_message' => 'Zaman aşımı (yarım kaldı)', 'finished_at' => now()]);

            $busy = ImportRun::where('supplier_feed_id', $feed->id)
                ->whereIn('status', [ImportStatus::Pending, ImportStatus::Running])
                ->exists();
            if ($busy) {
                return null;
            }

            return ImportRun::create([
                'supplier_feed_id' => $feed->id,
                'type' => $type,
                'status' => ImportStatus::Pending,
            ]);
        });

        if ($run) {
            RunImport::dispatch($run->id);
        }

        return $run;
    }
}
