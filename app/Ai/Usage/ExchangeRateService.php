<?php

namespace App\Ai\Usage;

use App\Models\ExchangeRate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

/**
 * Cotação USD→BRL: PTAX de venda do Banco Central, sincronizada diariamente.
 * Dia sem cotação (fim de semana/feriado) usa a última PTAX anterior.
 */
class ExchangeRateService
{
    /** @var array<string, array{rate: string, fallback: bool}> */
    private array $memo = [];

    /**
     * @return array{rate: string, fallback: bool}
     */
    public function usdBrlFor(CarbonInterface $at): array
    {
        $date = $at->toDateString();

        return $this->memo[$date] ??= $this->lookup($date);
    }

    /**
     * Busca a PTAX do período no Banco Central e grava as cotações que faltam.
     *
     * @return int quantidade de dias gravados ou atualizados
     */
    public function syncUsdBrl(CarbonInterface $from, CarbonInterface $to): int
    {
        $response = Http::timeout(20)
            ->retry(2, 500)
            ->get(rtrim((string) config('ai_usage.ptax_url'), '/').'/CotacaoDolarPeriodo(dataInicial=@dataInicial,dataFinalCotacao=@dataFinalCotacao)', [
                '@dataInicial' => "'".$from->format('m-d-Y')."'",
                '@dataFinalCotacao' => "'".$to->format('m-d-Y')."'",
                '$format' => 'json',
                '$select' => 'cotacaoVenda,dataHoraCotacao',
            ])
            ->throw();

        $byDate = [];

        foreach ((array) $response->json('value', []) as $row) {
            if (! isset($row['cotacaoVenda'], $row['dataHoraCotacao'])) {
                continue;
            }

            /** A última cotação do dia é a de fechamento. */
            $byDate[CarbonImmutable::parse($row['dataHoraCotacao'])->toDateString()] = (string) $row['cotacaoVenda'];
        }

        foreach ($byDate as $date => $rate) {
            ExchangeRate::query()->updateOrCreate(
                ['currency_pair' => ExchangeRate::USD_BRL, 'rate_date' => $date],
                ['rate' => $rate, 'source' => 'bcb_ptax'],
            );
        }

        $this->memo = [];

        return count($byDate);
    }

    /**
     * @return array{rate: string, fallback: bool}
     */
    private function lookup(string $date): array
    {
        $rate = ExchangeRate::query()
            ->where('currency_pair', ExchangeRate::USD_BRL)
            ->whereDate('rate_date', '<=', $date)
            ->orderByDesc('rate_date')
            ->value('rate');

        if ($rate === null) {
            return ['rate' => (string) config('ai_usage.fallback_usd_brl'), 'fallback' => true];
        }

        return ['rate' => (string) $rate, 'fallback' => false];
    }
}
