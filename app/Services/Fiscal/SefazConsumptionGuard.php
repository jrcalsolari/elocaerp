<?php

namespace App\Services\Fiscal;

use App\Support\Cache\GlobalCache;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Evita o cStat 656 (Consumo Indevido) sem atrasar a primeira transmissão.
 *
 * A SEFAZ bloqueia o CNPJ — e, na prática, o IP de saída — quando a mesma
 * nota é reenviada ou quando o webservice é chamado em rajada. ERPs seguram
 * isso localmente: a primeira nota segue na hora; repetição, duplo clique e
 * estouro de limite nem saem do servidor.
 */
class SefazConsumptionGuard
{
    public function enforced(): bool
    {
        return ! (bool) config('fiscal.sefaz.fake', true);
    }

    public function cooldownMessage(string $cnpj): ?string
    {
        if (! $this->enforced()) {
            return null;
        }

        $remaining = $this->cooldownRemainingSeconds($cnpj);
        if ($remaining <= 0) {
            return null;
        }

        $until = now()->addSeconds($remaining)->timezone(config('app.timezone'));

        return 'A SEFAZ bloqueou este CNPJ por consumo indevido até '.$until->format('d/m H:i')
            .'. Não reenvie antes disso: cada tentativa nova prolonga o bloqueio.'
            .' A nota segue pendente e será transmitida uma única vez nesse horário.';
    }

    public function cooldownRemainingSeconds(string $cnpj): int
    {
        $until = $this->cache()->get($this->cooldownKey($cnpj));
        if (! is_string($until) || $until === '') {
            return 0;
        }

        $seconds = Carbon::parse($until)->getTimestamp() - now()->getTimestamp();

        return max(0, $seconds);
    }

    public function recordConsumoIndevido(string $cnpj): Carbon
    {
        if (! $this->enforced()) {
            return now();
        }

        $minutes = max(1, (int) config('fiscal.consumption.cooldown_minutes', 60));
        $until = now()->addMinutes($minutes);
        $this->cache()->put($this->cooldownKey($cnpj), $until->toIso8601String(), $until);

        return $until;
    }

    /**
     * Uma rejeição 656 já gravada segura o CNPJ pelo tempo que falta,
     * mesmo se o cache tiver sido limpo. Não estende um bloqueio mais longo.
     */
    public function absorbStoredRejection(string $cnpj, mixed $rejectedAt): void
    {
        if (! $this->enforced() || $rejectedAt === null || $rejectedAt === '') {
            return;
        }

        $minutes = max(1, (int) config('fiscal.consumption.cooldown_minutes', 60));
        $until = Carbon::parse($rejectedAt)->addMinutes($minutes);
        if ($until->lessThanOrEqualTo(now())) {
            return;
        }

        $this->cache()->add($this->cooldownKey($cnpj), $until->toIso8601String(), $until);
    }

    public function forgetCooldown(string $cnpj): void
    {
        if (! $this->enforced() || $this->digits($cnpj) === 'sem-cnpj') {
            return;
        }

        $this->cache()->forget($this->cooldownKey($cnpj));
    }

    /**
     * Segundos até haver vaga no limite do CNPJ e no limite global do IP.
     * Zero significa que a vaga já foi reservada.
     */
    public function secondsUntilSlot(string $cnpj): int
    {
        if (! $this->enforced()) {
            return 0;
        }

        $cnpjLimiter = 'sefaz-nfe:'.$this->digits($cnpj);
        $perCnpj = max(1, (int) config('fiscal.consumption.per_cnpj_per_minute', 20));
        $globalMax = max(1, (int) config('fiscal.consumption.global_per_minute', 60));

        $limiter = $this->limiter();
        $cnpjWait = $limiter->tooManyAttempts($cnpjLimiter, $perCnpj)
            ? $limiter->availableIn($cnpjLimiter)
            : 0;
        $globalWait = $limiter->tooManyAttempts('sefaz-nfe:global', $globalMax)
            ? $limiter->availableIn('sefaz-nfe:global')
            : 0;
        $wait = max($cnpjWait, $globalWait);

        if ($wait > 0) {
            return $wait;
        }

        $limiter->hit($cnpjLimiter, 60);
        $limiter->hit('sefaz-nfe:global', 60);

        return 0;
    }

    /**
     * A mesma nota assinada não volta para a SEFAZ dentro da janela.
     * Correção de conteúdo (XML diferente) só espera o intervalo do duplo clique.
     */
    public function secondsUntilResend(string $documentId, string $payloadHash): int
    {
        if (! $this->enforced()) {
            return 0;
        }

        $sentAt = $this->cache()->get($this->sentAtKey($documentId));
        if (! is_string($sentAt) || $sentAt === '') {
            return 0;
        }

        $age = now()->getTimestamp() - Carbon::parse($sentAt)->getTimestamp();
        $identical = $this->cache()->get($this->hashKey($documentId)) === $payloadHash;
        $window = $identical
            ? (int) config('fiscal.consumption.same_payload_seconds', 180)
            : (int) config('fiscal.consumption.double_click_seconds', 15);

        return max(0, $window - $age);
    }

    public function rememberSend(string $documentId, string $payloadHash): void
    {
        if (! $this->enforced()) {
            return;
        }

        $ttl = max(
            (int) config('fiscal.consumption.same_payload_seconds', 180),
            (int) config('fiscal.consumption.double_click_seconds', 15),
        );

        $this->cache()->put($this->sentAtKey($documentId), now()->toIso8601String(), $ttl);
        $this->cache()->put($this->hashKey($documentId), $payloadHash, now()->addHours(6));
    }

    public function claimAutomaticRetry(string $documentId): bool
    {
        if (! $this->enforced()) {
            return false;
        }

        return $this->cache()->add($this->retryKey($documentId), 1, now()->addHours(6));
    }

    public function payloadHash(string $xml): string
    {
        return hash('sha256', $xml);
    }

    private function cache(): Repository
    {
        return GlobalCache::repository();
    }

    private function limiter(): RateLimiter
    {
        return new RateLimiter($this->cache());
    }

    private function cooldownKey(string $cnpj): string
    {
        return 'sefaz:cooldown:'.$this->digits($cnpj);
    }

    private function sentAtKey(string $documentId): string
    {
        return 'sefaz:sent-at:'.$documentId;
    }

    private function hashKey(string $documentId): string
    {
        return 'sefaz:payload:'.$documentId;
    }

    private function retryKey(string $documentId): string
    {
        return 'sefaz:656-retry:'.$documentId;
    }

    private function digits(string $cnpj): string
    {
        $digits = preg_replace('/\D/', '', $cnpj) ?? '';

        return $digits !== '' ? $digits : 'sem-cnpj';
    }
}
