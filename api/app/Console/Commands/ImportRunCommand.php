<?php

namespace App\Console\Commands;

use App\Domain\Import\Enums\ImportType;
use App\Domain\Import\Services\ImportRunner;
use App\Domain\Supply\Models\SupplierFeed;
use Illuminate\Console\Command;

class ImportRunCommand extends Command
{
    protected $signature = 'import:run {feed : supplier_feeds.id} {--type=full : full|stock}';

    protected $description = 'Feed import\'unu kuyruğa at';

    public function handle(ImportRunner $runner): int
    {
        $feed = SupplierFeed::with('supplier')->findOrFail($this->argument('feed'));
        $type = ImportType::tryFrom($this->option('type'));
        if (! $type) {
            $this->error('--type full veya stock olmalı');

            return self::FAILURE;
        }

        $run = $runner->start($feed, $type);
        if (! $run) {
            $this->warn('Bu feed için zaten çalışan bir import var.');

            return self::FAILURE;
        }

        $run->refresh();
        $this->info("Run #{$run->id} ({$type->value}) — {$feed->supplier->name}: {$run->status->value}");
        if ($run->stats) {
            $this->table(['Alan', 'Değer'], collect($run->stats)->map(fn ($v, $k) => [$k, $v])->values());
        }

        return self::SUCCESS;
    }
}
