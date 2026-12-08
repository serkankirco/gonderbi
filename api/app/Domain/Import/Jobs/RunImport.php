<?php

namespace App\Domain\Import\Jobs;

use App\Domain\Import\Download\FeedDownloader;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Mapping\MappingAdapter;
use App\Domain\Import\Models\ImportRun;
use App\Domain\Import\Parsing\StreamingXmlParser;
use App\Domain\Supply\Models\SupplierOffer;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * İndir → arşivle → akışlı parse → chunk dosyaları → ProcessImportChunk batch → FinalizeImport
 */
class RunImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public function __construct(public int $runId)
    {
        $this->onConnection(config('import.queue_connection'))->onQueue(config('import.queue'));
    }

    public function handle(FeedDownloader $downloader, StreamingXmlParser $parser): void
    {
        $run = ImportRun::with('feed.supplier')->findOrFail($this->runId);
        $feed = $run->feed;

        $run->update(['status' => ImportStatus::Running, 'started_at' => now()]);
        $feed->update(['last_run_at' => now()]);

        $stats = ['chunks' => 0, 'items' => 0];
        if ($run->type === ImportType::Full) {
            $stats['active_before'] = SupplierOffer::where('supplier_id', $feed->supplier_id)->where('is_active', true)->count();
        }

        $result = $downloader->download($feed, $run->type);

        if ($result->notModified) {
            // Veri değişmedi ama hâlâ geçerli: bayat sayılmasın
            SupplierOffer::where('supplier_id', $feed->supplier_id)->where('is_active', true)
                ->update(['last_seen_at' => now()]);
            $run->update([
                'status' => ImportStatus::Completed,
                'finished_at' => now(),
                'stats' => $stats + ['not_modified' => 1],
            ]);
            $feed->update(['last_success_at' => now()]);

            return;
        }

        $adapter = new MappingAdapter($feed->mapping);
        $disk = Storage::disk('local');
        $dir = "import-chunks/{$run->id}";
        $jobs = [];

        try {
            foreach ($parser->chunks($result->localPath, $adapter->itemElement(), config('import.chunk_size')) as $i => $chunk) {
                $path = "{$dir}/{$i}.xml";
                $disk->put($path, '<chunk>'.implode('', $chunk).'</chunk>');
                $jobs[] = new ProcessImportChunk($run->id, $path);
                $stats['items'] += count($chunk);
            }
        } finally {
            @unlink($result->localPath);
        }

        $stats['chunks'] = count($jobs);
        $run->update([
            'archive_path' => $result->archivePath,
            'stats' => array_merge($stats, ['bytes' => $result->bytes]),
        ]);
        $meta = ['etag' => $result->etag, 'last_modified' => $result->lastModified];

        if ($jobs === []) {
            FinalizeImport::dispatchSync($run->id, 0, $meta);

            return;
        }

        $runId = $run->id;

        // sync kuyrukta Bus::batch tüm chunk'ları tek DB transaction'ında koşar
        // (binlerce savepoint → Postgres kilit tablosu taşar). Sırayla işle.
        if (config('queue.connections.'.config('import.queue_connection').'.driver') === 'sync') {
            $failed = 0;
            foreach ($jobs as $job) {
                try {
                    app()->call([$job, 'handle']);
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                }
            }
            FinalizeImport::dispatchSync($runId, $failed, $meta);

            return;
        }

        Bus::batch($jobs)
            ->name("import:{$runId}")
            ->allowFailures()
            ->onConnection(config('import.queue_connection'))
            ->onQueue(config('import.queue'))
            ->finally(function (Batch $batch) use ($runId, $meta) {
                FinalizeImport::dispatch($runId, $batch->failedJobs, $meta);
            })
            ->dispatch();
    }

    public function failed(?Throwable $e): void
    {
        ImportRun::whereKey($this->runId)->update([
            'status' => ImportStatus::Failed,
            'finished_at' => now(),
            'error_message' => mb_substr((string) $e?->getMessage(), 0, 2000),
        ]);
        Storage::disk('local')->deleteDirectory("import-chunks/{$this->runId}");
    }
}
