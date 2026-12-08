<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class ImportPruneArchivesCommand extends Command
{
    protected $signature = 'import:prune-archives {--days= : varsayılan config(import.archive_retention_days)}';

    protected $description = 'Eski feed arşivlerini sil';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('import.archive_retention_days'));
        $cutoff = now()->subDays($days)->startOfDay();
        $disk = Storage::disk(config('import.archive_disk'));
        $deleted = 0;

        // Yapı: {supplier_id}/{Y-m-d}/...
        foreach ($disk->directories() as $supplierDir) {
            foreach ($disk->directories($supplierDir) as $dayDir) {
                $day = Carbon::createFromFormat('Y-m-d', basename($dayDir));
                if ($day && $day->startOfDay()->lt($cutoff)) {
                    $disk->deleteDirectory($dayDir);
                    $deleted++;
                }
            }
        }

        $this->info("{$deleted} günlük arşiv klasörü silindi ({$days} günden eski).");

        return self::SUCCESS;
    }
}
