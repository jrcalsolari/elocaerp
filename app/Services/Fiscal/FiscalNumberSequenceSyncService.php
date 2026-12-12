<?php

namespace App\Services\Fiscal;

use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FiscalNumberSequence;
use App\Support\Organization\LocationAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FiscalNumberSequenceSyncService
{
    /** @var list<string> */
    private const SYNCABLE_TYPES = [
        FiscalDocumentType::Nfe->value,
        FiscalDocumentType::Nfce->value,
        FiscalDocumentType::Nfse->value,
    ];

    public function __construct(
        private readonly FiscalNumberingService $numbering,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function sync(array $rows): void
    {
        $access = LocationAccess::resolveForAuthenticatedUser();
        $keptIds = [];

        DB::transaction(function () use ($rows, $access, &$keptIds) {
            foreach ($rows as $index => $row) {
                $keptIds[] = $this->upsertRow($row, $index, $access);
            }

            $deleteQuery = FiscalNumberSequence::query()->whereNotIn('id', $keptIds);
            $access->constrainBranchColumn($deleteQuery);

            foreach ($deleteQuery->get() as $sequence) {
                $this->assertCanDelete($sequence);
            }

            $deleteQuery->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function upsertRow(array $row, int $index, LocationAccess $access): string
    {
        $branchId = (string) ($row['branch_id'] ?? '');
        if ($branchId === '') {
            throw ValidationException::withMessages([
                "sequences.{$index}.branch_id" => 'Selecione a filial emissora.',
            ]);
        }

        $access->assertCanAccessBranch($branchId);

        $nextNumber = (int) ($row['next_number'] ?? 0);
        if ($nextNumber < 1) {
            throw ValidationException::withMessages([
                "sequences.{$index}.next_number" => 'Informe o próximo número (mínimo 1).',
            ]);
        }

        if (! empty($row['id'])) {
            $sequence = FiscalNumberSequence::query()->findOrFail($row['id']);
            $access->assertCanAccessBranch($sequence->branch_id);
            $branch = $sequence->branch ?? Branch::query()->findOrFail($sequence->branch_id);
            $type = FiscalDocumentType::tryFrom((string) $sequence->type);

            if ($type === null) {
                throw ValidationException::withMessages([
                    "sequences.{$index}.type" => 'Tipo fiscal inválido.',
                ]);
            }

            $environment = (string) ($sequence->environment ?? $branch->fiscal_environment ?? 'homologation');

            if ($this->numbering->numberIsTaken($branch, $type, (string) $sequence->series, $environment, $nextNumber)) {
                throw ValidationException::withMessages([
                    "sequences.{$index}.next_number" => "O número {$nextNumber} já está em uso nesta filial, série e ambiente.",
                ]);
            }

            $sequence->update(['next_number' => $nextNumber]);

            return $sequence->id;
        }

        $branch = Branch::query()->findOrFail($branchId);
        $environment = (string) ($branch->fiscal_environment ?? 'homologation');
        $typeValue = (string) ($row['type'] ?? '');
        $type = FiscalDocumentType::tryFrom($typeValue);

        if ($type === null || ! in_array($typeValue, self::SYNCABLE_TYPES, true)) {
            throw ValidationException::withMessages([
                "sequences.{$index}.type" => 'Tipo fiscal inválido.',
            ]);
        }

        $series = $this->seriesForNewRow($row, $index);

        if ($this->numbering->numberIsTaken($branch, $type, $series, $environment, $nextNumber)) {
            throw ValidationException::withMessages([
                "sequences.{$index}.next_number" => "O número {$nextNumber} já está em uso nesta filial, série e ambiente.",
            ]);
        }

        $sequence = FiscalNumberSequence::query()->updateOrCreate(
            [
                'branch_id' => $branch->id,
                'type' => $type->value,
                'series' => $series,
                'environment' => $environment,
            ],
            [
                'next_number' => $nextNumber,
            ],
        );

        return $sequence->id;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function seriesForNewRow(array $row, int $index): string
    {
        $series = trim((string) ($row['series'] ?? ''));

        if ($series === '') {
            throw ValidationException::withMessages([
                "sequences.{$index}.series" => 'Informe a série fiscal.',
            ]);
        }

        if (strlen($series) > 5) {
            throw ValidationException::withMessages([
                "sequences.{$index}.series" => 'A série fiscal pode ter no máximo 5 caracteres.',
            ]);
        }

        return $series;
    }

    private function assertCanDelete(FiscalNumberSequence $sequence): void
    {
        $branch = $sequence->branch ?? Branch::query()->find($sequence->branch_id);
        if (! $branch) {
            return;
        }

        $type = FiscalDocumentType::tryFrom((string) $sequence->type);
        if ($type === null) {
            return;
        }

        if ($this->numbering->sequenceHasDocuments(
            $branch,
            $type,
            (string) $sequence->series,
            (string) $sequence->environment,
        )) {
            throw ValidationException::withMessages([
                'sequences' => 'Não é possível remover a numeração fiscal que já possui documentos emitidos.',
            ]);
        }
    }
}
