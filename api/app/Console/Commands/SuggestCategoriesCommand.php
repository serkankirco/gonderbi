<?php

namespace App\Console\Commands;

use App\Domain\Supply\Jobs\SuggestCategoryMaps;
use Illuminate\Console\Command;

class SuggestCategoriesCommand extends Command
{
    protected $signature = 'catalog:suggest-categories
        {--supplier= : Sadece bu tedarikçi id}
        {--redo : Önerisi olanları da yeniden öner}
        {--queue : Kuyruğa at (varsayılan: hemen çalıştır)}';

    protected $description = 'Eşleşme bekleyen tedarikçi kategorileri için AI önerisi üretir (onay panelden).';

    public function handle(): int
    {
        if (blank(config('services.anthropic.key'))) {
            $this->error('ANTHROPIC_API_KEY tanımlı değil (api/.env).');

            return self::FAILURE;
        }

        $supplier = $this->option('supplier') ? (int) $this->option('supplier') : null;
        $redo = (bool) $this->option('redo');
        $count = SuggestCategoryMaps::pendingQuery($supplier, $redo)->count();
        $this->info("{$count} kategori öneri bekliyor.");

        if ($this->option('queue')) {
            SuggestCategoryMaps::dispatch($supplier, $redo);
            $this->info('Kuyruğa atıldı.');

            return self::SUCCESS;
        }

        // Senkron: parti parti, kendi kendini yeniden kuyruğa atmadan
        $since = now()->toIso8601String();
        $bar = $this->output->createProgressBar($count);
        do {
            $more = app()->call([new SuggestCategoryMaps($supplier, $redo, $since), 'handleBatch']);
            if ($more === null) {
                $this->newLine();
                $this->warn('Başka bir öneri işi çalışıyor; sonra tekrar dene.');

                return self::FAILURE;
            }
            $bar->advance(SuggestCategoryMaps::BATCH);
        } while ($more);
        $bar->finish();
        $this->newLine();

        return self::SUCCESS;
    }
}
