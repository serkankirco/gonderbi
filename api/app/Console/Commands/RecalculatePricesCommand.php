<?php

namespace App\Console\Commands;

use App\Domain\Catalog\Services\VariantRecalculator;
use App\Domain\Pricing\Jobs\RecalculatePrices;
use Illuminate\Console\Command;

/** Fiyat formülü/ayarı değişince (ör. deploy sonrası) tüm vitrin fiyatlarını yeniden hesapla. */
class RecalculatePricesCommand extends Command
{
    protected $signature = 'pricing:recalculate {--queue : Kuyruğa at, beklemeden dön}';

    protected $description = 'Teklifli tüm varyantların fiyatını yeniden hesapla';

    public function handle(VariantRecalculator $recalculator): int
    {
        if ($this->option('queue')) {
            RecalculatePrices::dispatch();
            $this->info('Kuyruğa alındı.');

            return self::SUCCESS;
        }

        $t = microtime(true);
        (new RecalculatePrices)->handle($recalculator);
        $this->info(sprintf('Tamam (%.1f sn). Ayrıntı: storage/logs/laravel.log', microtime(true) - $t));

        return self::SUCCESS;
    }
}
