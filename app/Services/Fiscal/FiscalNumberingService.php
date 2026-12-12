<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FiscalDocument;
use App\Models\FiscalNumberSequence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FiscalNumberingService
{
    public function defaultSeries(FiscalDocumentType $type): string
    {
        return match ($type) {
            FiscalDocumentType::Nfse => '900',
            default => '1',
        };
    }

    public function allocate(
        Branch $branch,
        FiscalDocumentType $type,
        ?string $series = null,
    ): array {
        $environment = $branch->fiscal_environment ?? 'homologation';
        $series ??= $this->defaultSeries($type);

        return DB::transaction(function () use ($branch, $type, $series, $environment) {
            $sequence = FiscalNumberSequence::query()
                ->where('branch_id', $branch->id)
                ->where('type', $type->value)
                ->where('series', $series)
                ->where('environment', $environment)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = FiscalNumberSequence::query()->create([
                    'branch_id' => $branch->id,
                    'type' => $type->value,
                    'series' => $series,
                    'environment' => $environment,
                    'next_number' => 1,
                ]);

                $sequence = FiscalNumberSequence::query()
                    ->whereKey($sequence->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $number = (int) $sequence->next_number;
            $hops = 0;

            while ($this->numberIsTaken($branch, $type, $series, $environment, $number) && $hops < 100) {
                $number++;
                $hops++;
            }

            if ($this->numberIsTaken($branch, $type, $series, $environment, $number)) {
                throw new RuntimeException('Não foi possível alocar um número fiscal livre.');
            }

            $sequence->update(['next_number' => $number + 1]);

            return [
                'number' => (string) $number,
                'series' => $series,
                'environment' => $environment,
            ];
        });
    }

    public function release(
        Branch $branch,
        FiscalDocumentType $type,
        string $series,
        string $number,
        ?string $exceptDocumentId = null,
    ): bool {
        $environment = $branch->fiscal_environment ?? 'homologation';
        $numeric = (int) $number;

        if ($numeric <= 0) {
            return false;
        }

        return DB::transaction(function () use ($branch, $type, $series, $environment, $numeric, $exceptDocumentId) {
            $sequence = FiscalNumberSequence::query()
                ->where('branch_id', $branch->id)
                ->where('type', $type->value)
                ->where('series', $series)
                ->where('environment', $environment)
                ->lockForUpdate()
                ->first();

            if (! $sequence || (int) $sequence->next_number !== $numeric + 1) {
                return false;
            }

            if ($this->hasNumberAtOrAfter($branch, $type, $series, $environment, $numeric, $exceptDocumentId)) {
                return false;
            }

            $sequence->update(['next_number' => max(1, $numeric)]);

            return true;
        });
    }

    /**
     * Número já gravado em outro documento da mesma série. Inclui NF autorizada,
     * para a próxima alocação não retransmitir uma numeração que já teve protocolo.
     */
    public function numberIsTaken(
        Branch $branch,
        FiscalDocumentType $type,
        string $series,
        string $environment,
        int $number,
        ?string $exceptDocumentId = null,
    ): bool {
        return $this->numberedDocuments($branch, $type, $series, $environment, $exceptDocumentId)
            ->whereRaw('CAST(number AS '.$this->integerCast().') = ?', [$number])
            ->exists();
    }

    public function sequenceHasDocuments(
        Branch $branch,
        FiscalDocumentType $type,
        string $series,
        string $environment,
    ): bool {
        return $this->numberedDocuments($branch, $type, $series, $environment, null)->exists();
    }

    private function hasNumberAtOrAfter(
        Branch $branch,
        FiscalDocumentType $type,
        string $series,
        string $environment,
        int $number,
        ?string $exceptDocumentId = null,
    ): bool {
        return $this->numberedDocuments($branch, $type, $series, $environment, $exceptDocumentId)
            ->whereRaw('CAST(number AS '.$this->integerCast().') >= ?', [$number])
            ->exists();
    }

    /**
     * @return Builder<FiscalDocument>
     */
    private function numberedDocuments(
        Branch $branch,
        FiscalDocumentType $type,
        string $series,
        string $environment,
        ?string $exceptDocumentId,
    ): Builder {
        return FiscalDocument::query()
            ->where('branch_id', $branch->id)
            ->where('type', $type->value)
            ->where('series', $series)
            ->where(function ($query) use ($environment) {
                $query->where('environment', $environment)->orWhereNull('environment');
            })
            ->when($exceptDocumentId, fn ($query) => $query->whereKeyNot($exceptDocumentId))
            ->whereNotNull('number');
    }

    private function integerCast(): string
    {
        return DB::connection()->getDriverName() === 'sqlite' ? 'INTEGER' : 'SIGNED';
    }
}
