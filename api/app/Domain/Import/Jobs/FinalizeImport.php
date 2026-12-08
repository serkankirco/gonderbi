<?php

namespace App\Domain\Import\Jobs;

use App\Domain\Catalog\Services\VariantRecalculator;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Notifications\ImportNeedsReview;
use App\Domain\Supply\Models\SupplierOffer;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Full run sonu: kill switch kontrolü (§5.4) → görülmeyen teklifleri kapat → rapor.
 */
class FinalizeImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public function __construct(public int $runId, public int $failedChunks = 0, public array $meta = [])
    {
        $this->onConnection(config('import.queue_connection'))->onQueue(config('import.queue'));
    }

    public function handle(VariantRecalculator $recalculator): void
    {
        $run = ImportRun::with('feed')->findOrFail($this->runId);
        $feed = $run->feed;
        Storage::disk('local')->deleteDirectory("import-chunks/{$run->id}");

        $stats = $run->stats ?? [];
        $update = ['finished_at' => now()];

        if ($this->failedChunks > 0) {
            // Eksik veriyle deaktivasyon yapılmaz
            $run->update($update + [
                'status' => ImportStatus::Failed,
                'error_message' => "{$this->failedChunks} chunk başarısız oldu; deaktivasyon uygulanmadı.",
            ]);

            return;
        }

        if ($run->type === ImportType::Full) {
            $before = (int) ($stats['active_before'] ?? 0);
            $after = SupplierOffer::where('supplier_id', $feed->supplier_id)
                ->where('last_import_run_id', $run->id)->where('is_active', true)->count();
            $stats['active_after'] = $after;

            $minAllowed = $before * (1 - (float) config('import.kill_switch_drop_ratio'));
            if ($before > 0 && $after < $minAllowed) {
                $stats['kill_switch'] = 1;
                $run->update($update + ['status' => ImportStatus::NeedsReview, 'stats' => $stats,
                    'error_message' => "Aktif teklif {$before} → {$after}: %".round((1 - $after / $before) * 100)
                        .' düşüş. Deaktivasyon uygulanmadı, inceleyin.']);
                $this->notifyAdmins($run);

                return;
            }

            $stats['deactivated'] = $this->deactivateUnseen($feed->supplier_id, $run->id, $recalculator);
        }

        $run->update($update + ['status' => ImportStatus::Completed, 'stats' => $stats]);
        $feed->update(array_filter([
            'last_success_at' => now(),
            'etag' => $this->meta['etag'] ?? null,
            'last_modified' => $this->meta['last_modified'] ?? null,
        ]));
    }

    private function deactivateUnseen(int $supplierId, int $runId, VariantRecalculator $recalculator): int
    {
        $query = SupplierOffer::where('supplier_id', $supplierId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('last_import_run_id')->orWhere('last_import_run_id', '!=', $runId));

        $variantIds = (clone $query)->whereNotNull('variant_id')->pluck('variant_id');
        $count = $query->update(['is_active' => false, 'updated_at' => now()]);
        $recalculator->recalculate($variantIds);

        return $count;
    }

    private function notifyAdmins(ImportRun $run): void
    {
        $admins = User::whereHas('roles', fn ($q) => $q->where('name', 'admin'))->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, new ImportNeedsReview($run));
        }
        logger()->warning('Import kill switch', ['run' => $run->id, 'message' => $run->error_message]);
    }
}
