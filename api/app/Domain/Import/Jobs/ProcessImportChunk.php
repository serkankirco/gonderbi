<?php

namespace App\Domain\Import\Jobs;

use App\Domain\Catalog\Services\VariantRecalculator;
use App\Domain\Import\Exceptions\InvalidFeedItem;
use App\Domain\Import\Mapping\MappingAdapter;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Parsing\StreamingXmlParser;
use App\Domain\Import\Services\ImportStats;
use App\Domain\Import\Services\OfferUpserter;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Bir chunk (≤500 ürün): normalize → doğrula → eşleştir → upsert → fiyat.
 * Hatalı ürün import_errors'a yazılır, iş durmaz (§5.1 adım 4).
 */
class ProcessImportChunk implements ShouldQueue
{
    use Batchable, Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public int $runId, public string $chunkPath)
    {
        $this->onConnection(config('import.queue_connection'))->onQueue(config('import.queue'));
    }

    public function handle(StreamingXmlParser $parser, VariantRecalculator $recalculator): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $run = ImportRun::with('feed.supplier')->findOrFail($this->runId);
        $adapter = new MappingAdapter($run->feed->mapping);
        $stats = new ImportStats;
        $upserter = new OfferUpserter($run->feed->supplier, $run, $stats);

        $disk = Storage::disk('local');
        $errors = [];
        $touched = [];

        foreach ($parser->items($disk->path($this->chunkPath), $adapter->itemElement()) as $xml) {
            $sku = null;
            try {
                $item = $adapter->adapt(StreamingXmlParser::toElement($xml));
                $sku = $item->parentSku;
                array_push($touched, ...$upserter->upsert($item));
                $stats->add('processed');
            } catch (InvalidFeedItem $e) {
                $stats->add('errors');
                $errors[] = $this->error($e->supplierSku, $e->errorCode, $e->getMessage(), $xml);
            } catch (Throwable $e) {
                report($e);
                $stats->add('errors');
                $errors[] = $this->error($sku, 'processing_error', $e->getMessage(), $xml);
            }
        }

        foreach (array_chunk($errors, 200) as $batch) {
            DB::table('import_errors')->insert($batch);
        }

        $stats->add('prices_changed', $recalculator->recalculate($touched));
        $stats->flush($run);
        $disk->delete($this->chunkPath);
    }

    private function error(?string $sku, string $code, string $message, string $xml): array
    {
        return [
            'import_run_id' => $this->runId,
            'supplier_sku' => $sku ? mb_substr($sku, 0, 128) : null,
            'code' => $code,
            'message' => mb_substr($message, 0, 1000),
            'payload' => json_encode(['xml' => mb_substr($xml, 0, 4000)]),
            'created_at' => now(),
        ];
    }
}
