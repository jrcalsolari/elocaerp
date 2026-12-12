<?php

namespace App\Ai\Capabilities\Results;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CommercialDocumentScreens;
use App\Enums\CommercialDocumentType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Confere referências a registros citadas nos resultados: o registro existe neste tenant, o usuário pode vê-lo,
 * e devolve rótulo vindo do banco + onde abrir (tela e modal). Referências que falham são descartadas.
 */
class RecordReferenceResolver
{
    /** Tipos que podem ser citados em resultados (além dos que a tela pode abrir como registro atual). */
    public const REFERENCE_TYPES = AiAssistantContext::RECORD_ENTITY_TYPES;

    /**
     * @param  list<mixed>  $references
     * @return list<array{entity_type: string, id: string, label: string, open: array{route: string, modal: string, record_id?: string}}>
     */
    public function resolveMany(array $references, User $user): array
    {
        $byType = [];

        foreach ($references as $reference) {
            if (! is_array($reference)) {
                continue;
            }

            $type = $reference['entity_type'] ?? null;
            $id = $reference['id'] ?? null;

            if (is_string($type) && in_array($type, self::REFERENCE_TYPES, true) && is_string($id) && Str::isUuid($id)) {
                $byType[$type][$id] = true;
            }
        }

        $resolved = [];

        foreach ($byType as $type => $ids) {
            foreach ($this->resolveType($type, array_keys($ids), $user) as $id => $record) {
                $resolved["{$type}:{$id}"] = $record;
            }
        }

        $ordered = [];

        foreach ($references as $reference) {
            $key = is_array($reference) ? (($reference['entity_type'] ?? '').':'.($reference['id'] ?? '')) : null;

            if ($key !== null && isset($resolved[$key])) {
                $ordered[$key] = $resolved[$key];
            }
        }

        return array_values($ordered);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array{entity_type: string, id: string, label: string, open: array{route: string, modal: string}}>
     */
    private function resolveType(string $type, array $ids, User $user): array
    {
        return match ($type) {
            'commercial_document' => $this->commercialDocuments($ids, $user),
            'financial_title' => $this->financialTitles($ids, $user),
            'partner' => $this->simple('partners', 'partner', $ids, $user, 'partners.view', 'partners.index', 'edit', 'name'),
            'product' => $this->simple('products', 'product', $ids, $user, 'products.view', 'products.index', 'edit', 'name'),
            'asset' => $this->assets($ids, $user),
            'fiscal_document' => $this->fiscalDocuments($ids, $user),
            'billing_cycle' => $this->billingCycles($ids, $user),
            'field_visit' => $this->fieldVisits($ids, $user),
            'field_expense' => $this->fieldExpenses($ids, $user),
            'bank_slip' => $this->bankSlips($ids, $user),
            default => [],
        };
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function commercialDocuments(array $ids, User $user): array
    {
        $result = [];

        $rows = DB::table('commercial_documents')
            ->whereNull('deleted_at')
            ->whereIn('id', $ids)
            ->get(['id', 'type', 'number']);

        foreach ($rows as $row) {
            $screen = CommercialDocumentScreens::screenForType($row->type);

            if ($screen === null || ! $user->can($screen['permission'])) {
                continue;
            }

            $label = CommercialDocumentType::tryFrom($row->type)?->label() ?? 'Documento';

            $result[$row->id] = [
                'entity_type' => 'commercial_document',
                'id' => $row->id,
                'label' => trim("{$label} {$row->number}"),
                'open' => ['route' => $screen['route'], 'modal' => $screen['show_modal']],
            ];
        }

        return $result;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function financialTitles(array $ids, User $user): array
    {
        if (! $user->can('financial.titles.view')) {
            return [];
        }

        $result = [];

        $rows = DB::table('financial_titles')
            ->whereNull('deleted_at')
            ->whereIn('id', $ids)
            ->get(['id', 'type', 'description', 'due_date', 'amount']);

        foreach ($rows as $row) {
            $amount = 'R$ '.number_format((float) $row->amount, 2, ',', '.');

            $result[$row->id] = [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => trim(($row->description ?: 'Título')." · {$amount} · venc. ".date('d/m/Y', strtotime((string) $row->due_date))),
                'open' => [
                    'route' => $row->type === 'payable' ? 'financial.titles.payable' : 'financial.titles.receivable',
                    'modal' => 'show-title',
                ],
            ];
        }

        return $result;
    }

    /**
     * Equipamento abre no cadastro do produto dono (não há tela própria de equipamento).
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function assets(array $ids, User $user): array
    {
        if (! $user->can('products.view')) {
            return [];
        }

        return DB::table('assets')
            ->join('products', 'products.id', '=', 'assets.product_id')
            ->whereNull('assets.deleted_at')
            ->whereNull('products.deleted_at')
            ->whereIn('assets.id', $ids)
            ->get(['assets.id', 'assets.asset_tag', 'assets.serial_number', 'assets.product_id', 'products.name'])
            ->mapWithKeys(fn ($row) => [$row->id => [
                'entity_type' => 'asset',
                'id' => $row->id,
                'label' => trim($row->name.' · '.($row->asset_tag ?: $row->serial_number ?: 'equipamento'), ' ·'),
                'open' => ['route' => 'products.index', 'modal' => 'edit', 'record_id' => $row->product_id],
            ]])
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function fiscalDocuments(array $ids, User $user): array
    {
        if (! $user->can('fiscal.documents.view')) {
            return [];
        }

        return DB::table('fiscal_documents')
            ->whereNull('deleted_at')
            ->whereIn('id', $ids)
            ->get(['id', 'type', 'number', 'series', 'status'])
            ->mapWithKeys(fn ($row) => [$row->id => [
                'entity_type' => 'fiscal_document',
                'id' => $row->id,
                'label' => trim(strtoupper((string) $row->type).' '.($row->number ?: 'sem número').($row->series ? "/{$row->series}" : '')),
                'open' => ['route' => 'fiscal.documents.index', 'modal' => 'show-fiscal'],
            ]])
            ->all();
    }

    /**
     * Ciclo de faturamento abre na locação dona.
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function billingCycles(array $ids, User $user): array
    {
        if (! $user->can('commercial.rentals.view')) {
            return [];
        }

        $screen = CommercialDocumentScreens::screenForType(CommercialDocumentType::Rental->value);

        return DB::table('billing_cycles')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'billing_cycles.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->whereIn('billing_cycles.id', $ids)
            ->get(['billing_cycles.id', 'billing_cycles.cycle_number', 'billing_cycles.period_start', 'billing_cycles.period_end', 'commercial_documents.id as document_id', 'commercial_documents.number'])
            ->mapWithKeys(fn ($row) => [$row->id => [
                'entity_type' => 'billing_cycle',
                'id' => $row->id,
                'label' => "Locação {$row->number} · ciclo {$row->cycle_number} (".date('d/m', strtotime((string) $row->period_start)).'–'.date('d/m/Y', strtotime((string) $row->period_end)).')',
                'open' => ['route' => $screen['route'], 'modal' => $screen['show_modal'], 'record_id' => $row->document_id],
            ]])
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function bankSlips(array $ids, User $user): array
    {
        if (! $user->can('financial.boletos.view')) {
            return [];
        }

        return DB::table('bank_slips')
            ->join('financial_titles', 'financial_titles.id', '=', 'bank_slips.financial_title_id')
            ->whereNull('financial_titles.deleted_at')
            ->whereIn('bank_slips.id', $ids)
            ->get(['bank_slips.id', 'bank_slips.our_number', 'financial_titles.description'])
            ->mapWithKeys(fn ($row) => [$row->id => [
                'entity_type' => 'bank_slip',
                'id' => $row->id,
                'label' => 'Boleto '.$row->our_number.($row->description ? ' · '.$row->description : ''),
                'open' => ['route' => 'financial.boletos.index', 'modal' => 'index'],
            ]])
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function fieldVisits(array $ids, User $user): array
    {
        if (! $user->can('field.visits.view')) {
            return [];
        }

        return DB::table('field_visits')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'field_visits.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->whereIn('field_visits.id', $ids)
            ->get(['field_visits.id', 'field_visits.sequence', 'commercial_documents.number'])
            ->mapWithKeys(fn ($row) => [$row->id => [
                'entity_type' => 'field_visit',
                'id' => $row->id,
                'label' => trim(($row->number ? "O.S. {$row->number} · " : '').'visita #'.$row->sequence),
                'open' => ['route' => 'field.visits.index', 'modal' => 'show'],
            ]])
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function fieldExpenses(array $ids, User $user): array
    {
        if (! $user->can('field.expenses.view')) {
            return [];
        }

        return DB::table('field_expenses')
            ->whereIn('id', $ids)
            ->get(['id', 'description', 'amount'])
            ->mapWithKeys(fn ($row) => [$row->id => [
                'entity_type' => 'field_expense',
                'id' => $row->id,
                'label' => ($row->description ?: 'Despesa de campo').' · R$ '.number_format((float) $row->amount, 2, ',', '.'),
                'open' => ['route' => 'field.expenses.index', 'modal' => 'edit'],
            ]])
            ->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, mixed>>
     */
    private function simple(string $table, string $type, array $ids, User $user, string $permission, string $route, string $modal, string $labelColumn): array
    {
        if (! $user->can($permission)) {
            return [];
        }

        return DB::table($table)
            ->whereNull('deleted_at')
            ->whereIn('id', $ids)
            ->get(['id', $labelColumn])
            ->mapWithKeys(fn ($row) => [$row->id => [
                'entity_type' => $type,
                'id' => $row->id,
                'label' => (string) $row->{$labelColumn},
                'open' => ['route' => $route, 'modal' => $modal],
            ]])
            ->all();
    }
}
