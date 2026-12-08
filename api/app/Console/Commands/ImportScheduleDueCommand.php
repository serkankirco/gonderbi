<?php

namespace App\Console\Commands;

use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportRunner;
use App\Domain\Supply\Models\SupplierFeed;
use Cron\CronExpression;
use Illuminate\Console\Command;

/**
 * Her dakika: zamanı gelen feed'leri başlat (full_sync_cron / stock_sync_cron, Europe/Istanbul).
 * Aynı dakikada ikisi de geliyorsa full öncelikli (stok verisini zaten içerir).
 */
class ImportScheduleDueCommand extends Command
{
    protected $signature = 'import:schedule-due';

    protected $description = 'Zamanı gelen feed import\'larını başlat';

    public function handle(ImportRunner $runner): int
    {
        $now = now('Europe/Istanbul');

        SupplierFeed::where('is_active', true)
            ->whereHas('supplier', fn ($q) => $q->where('is_active', true))
            ->each(function (SupplierFeed $feed) use ($runner, $now) {
                $type = match (true) {
                    $this->due($feed->full_sync_cron, $now) => ImportType::Full,
                    $this->due($feed->stock_sync_cron, $now) => ImportType::Stock,
                    default => null,
                };
                if ($type && $run = $runner->start($feed, $type)) {
                    $this->line("Feed #{$feed->id}: {$type->value} run #{$run->id}");
                }
            });

        return self::SUCCESS;
    }

    private function due(?string $cron, $now): bool
    {
        return $cron && CronExpression::isValidExpression($cron) && (new CronExpression($cron))->isDue($now);
    }
}
