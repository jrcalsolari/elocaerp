<?php

namespace App\Console\Commands;

use App\Ai\Usage\ExchangeRateService;
use Illuminate\Console\Command;
use Throwable;

class SyncExchangeRatesCommand extends Command
{
    protected $signature = 'exchange-rates:sync {--days=7 : Quantos dias para trás buscar}';

    protected $description = 'Sincroniza a PTAX USD→BRL do Banco Central usada nos custos de IA';

    public function handle(ExchangeRateService $rates): int
    {
        $days = max(1, (int) $this->option('days'));

        try {
            $saved = $rates->syncUsdBrl(now()->subDays($days), now());
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Não foi possível consultar a PTAX: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("{$saved} cotação(ões) USD→BRL gravadas.");

        return self::SUCCESS;
    }
}
