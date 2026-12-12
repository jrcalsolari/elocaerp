<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Enums\CommercialDocumentType;
use App\Enums\CommercialItemIntent;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocumentItem;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantSettingService;
use App\Support\Brazilian\BrazilianInputNormalizer;
use App\Support\CalendarDate;
use Illuminate\Support\Collection;

abstract class BasePrintAssembler
{
    public function __construct(
        protected readonly TenantSettingService $tenantSettings,
        protected readonly CompanyLogoService $companyLogo,
    ) {}

    /**
     * @return array<string, mixed>
     */
    protected function baseContext(?Branch $branch = null, ?Partner $partner = null): array
    {
        $branch ??= Branch::query()->where('active', true)->orderByDesc('is_main')->first();
        $main = Branch::query()->where('is_main', true)->first() ?? $branch;
        $partner?->loadMissing('addresses');

        $now = now();

        return [
            'empresa' => $this->mapOrganization($main, (string) $this->tenantSettings->get('company_name', config('app.name'))),
            'filial' => $this->mapOrganization($branch),
            'parceiro' => $this->mapPartner($partner),
            'data' => [
                'hoje' => $now->format('d/m/Y'),
                'agora' => $now->format('d/m/Y H:i'),
                'extenso' => $now->locale('pt_BR')->translatedFormat('j \d\e F \d\e Y'),
                'mes' => $now->locale('pt_BR')->translatedFormat('F'),
                'ano' => $now->format('Y'),
            ],
            'pagina' => '1',
            'paginas' => '1',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapOrganization(?Branch $branch, ?string $displayName = null): array
    {
        $address = is_array($branch?->address) ? $branch->address : [];

        return [
            'nome' => $displayName ?: ($branch?->name ?? ''),
            'razao' => $branch?->name ?? '',
            'fantasia' => $branch?->trade_name ?? $branch?->name ?? '',
            'documento' => $this->displayDocument($branch?->document),
            'ie' => $branch?->state_registration ?? '',
            'im' => $branch?->municipal_registration ?? '',
            'email' => $branch?->email ?? '',
            'telefone' => $this->displayPhone($branch?->phone),
            'cnae' => $branch?->cnae ?? '',
            'endereco' => $this->formatAddress($address ?: null),
            'logradouro' => (string) ($address['street'] ?? ''),
            'numero' => (string) ($address['number'] ?? ''),
            'complemento' => (string) ($address['complement'] ?? ''),
            'bairro' => (string) ($address['neighborhood'] ?? ''),
            'cidade' => (string) ($address['city'] ?? ''),
            'municipio' => (string) ($address['city'] ?? ''),
            'uf' => (string) ($address['state'] ?? ''),
            'cep' => $this->displayCep($address['zip'] ?? $address['zip_code'] ?? null),
            'logo' => $this->companyLogo->printSrc() ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapPartner(?Partner $partner): array
    {
        $primary = $partner?->addresses?->firstWhere('is_primary', true)
            ?? $partner?->addresses?->first();

        return [
            'nome' => $partner?->name ?? '',
            'razao' => $partner?->legal_name ?? $partner?->name ?? '',
            'fantasia' => $partner?->trade_name ?? '',
            'documento' => $this->displayDocument($partner?->document),
            'ie' => $partner?->state_registration ?? '',
            'im' => $partner?->municipal_registration ?? '',
            'rg' => $partner?->identity_document ?? '',
            'email' => $partner?->email ?? '',
            'telefone' => $this->displayPhone($partner?->phone),
            'telefone2' => $this->displayPhone($partner?->phone_2),
            'whatsapp' => $this->displayPhone($partner?->whatsapp),
            'website' => $partner?->website ?? '',
            'endereco' => $this->formatPartnerAddress($primary),
            'logradouro' => $primary?->street ?? '',
            'numero' => $primary?->number ?? '',
            'complemento' => $primary?->complement ?? '',
            'bairro' => $primary?->neighborhood ?? '',
            'cidade' => $primary?->city ?? '',
            'uf' => $primary?->state ?? '',
            'cep' => $this->displayCep($primary?->zip_code),
            'observacoes' => $partner?->public_notes ?? '',
            'custom' => $this->scalarMap($partner?->custom_fields),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapTitle(FinancialTitle $title): array
    {
        $title->loadMissing(['costCenter', 'chartOfAccount', 'paymentMethod']);

        $installment = $title->installment;
        $installmentsTotal = $title->installments_total;

        return [
            'descricao' => $title->description ?? '',
            'numero' => strtoupper(substr((string) $title->uuid, 0, 8)),
            'uuid' => (string) $title->uuid,
            'tipo' => $this->titleTypeLabel($title),
            'status' => $this->titleStatusLabel($title),
            'valor' => $this->money($title->amount),
            'bruto' => $this->money($title->gross_amount ?? $title->amount),
            'retencao' => $this->money($title->withholding_amount ?? 0),
            'juros' => $this->money($title->interest_amount ?? 0),
            'desconto' => $this->money($title->discount_amount ?? 0),
            'vencimento' => $this->date($title->due_date),
            'emissao' => $this->date($title->issue_date),
            'competencia' => $this->date($title->competence_date),
            'parcela' => $installment !== null ? (string) $installment : '',
            'parcelas' => $installmentsTotal !== null ? (string) $installmentsTotal : '',
            'parcela_label' => ($installment !== null && $installmentsTotal !== null)
                ? $installment.'/'.$installmentsTotal
                : '',
            'pago' => $this->money($title->paid_amount ?? 0),
            'saldo' => $this->money($title->remainingAmount()),
            'centro_custo' => $title->costCenter?->name ?? '',
            'conta_contabil' => $title->chartOfAccount?->name ?? '',
            'forma_pagamento' => $title->paymentMethod?->name ?? '',
            'observacoes' => $title->notes ?? '',
            'custom' => $this->scalarMap($title->custom_fields),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $address
     */
    protected function formatAddress(?array $address): string
    {
        if ($address === null) {
            return '';
        }

        $zip = $address['zip'] ?? $address['zip_code'] ?? null;
        $parts = array_filter([
            $address['street'] ?? null,
            $address['number'] ?? null,
            $address['complement'] ?? null,
            $address['neighborhood'] ?? null,
            $address['city'] ?? null,
            $address['state'] ?? null,
            filled($zip) ? $this->displayCep($zip) : null,
        ], fn ($part) => filled($part));

        return implode(', ', $parts);
    }

    protected function displayDocument(?string $value): string
    {
        return BrazilianInputNormalizer::formatDocument($value) ?? '';
    }

    protected function displayPhone(?string $value): string
    {
        return BrazilianInputNormalizer::formatPhone($value) ?? '';
    }

    protected function displayCep(mixed $value): string
    {
        if (! is_string($value) && ! is_int($value)) {
            return '';
        }

        return BrazilianInputNormalizer::formatCep((string) $value) ?? '';
    }

    protected function formatPartnerAddress(?PartnerAddress $address): string
    {
        if ($address === null) {
            return '';
        }

        return $this->formatAddress([
            'street' => $address->street,
            'number' => $address->number,
            'complement' => $address->complement,
            'neighborhood' => $address->neighborhood,
            'city' => $address->city,
            'state' => $address->state,
            'zip' => $address->zip_code,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $fields
     * @return array<string, string>
     */
    protected function scalarMap(?array $fields): array
    {
        $out = [];

        foreach ($fields ?? [] as $key => $value) {
            $out[(string) $key] = is_scalar($value) || $value === null ? (string) ($value ?? '') : '';
        }

        return $out;
    }

    protected function money(mixed $value): string
    {
        if (! is_numeric($value)) {
            return '—';
        }

        return 'R$ '.number_format((float) $value, 2, ',', '.');
    }

    protected function titleTypeLabel(FinancialTitle $title): string
    {
        $type = $title->type;

        if ($type instanceof FinancialTitleType) {
            return $type->label();
        }

        return match ((string) $type) {
            'receivable' => FinancialTitleType::Receivable->label(),
            'payable' => FinancialTitleType::Payable->label(),
            default => (string) $type,
        };
    }

    protected function titleStatusLabel(FinancialTitle $title): string
    {
        return match ($title->displayStatus()) {
            'open' => 'Em aberto',
            'partial' => 'Parcial',
            'paid' => 'Pago',
            'cancelled', 'canceled' => 'Cancelado',
            'overdue' => 'Vencido',
            default => (string) $title->status,
        };
    }

    protected function commercialTypeLabel(mixed $type): string
    {
        if ($type instanceof CommercialDocumentType) {
            return $type->label();
        }

        return (string) $type;
    }

    protected function fiscalTypeLabel(mixed $type): string
    {
        if ($type instanceof FiscalDocumentType) {
            return $type->label();
        }

        return match ((string) $type) {
            'nfse' => FiscalDocumentType::Nfse->label(),
            'nfe' => FiscalDocumentType::Nfe->label(),
            'nfce' => FiscalDocumentType::Nfce->label(),
            'rental_invoice' => FiscalDocumentType::RentalInvoice->label(),
            default => (string) $type,
        };
    }

    protected function date(mixed $value): string
    {
        return CalendarDate::formatBr($value);
    }

    /**
     * @param  list<CommercialDocumentItem>|Collection  $items
     * @return list<array<string, mixed>>
     */
    protected function mapCommercialItems($items, ?CommercialDocumentType $documentType = null): array
    {
        return collect($items)->map(function ($item) use ($documentType) {
            $item->loadMissing('product');

            $intent = $item->commercial_intent instanceof CommercialItemIntent
                ? $item->commercial_intent
                : CommercialItemIntent::tryFrom((string) ($item->commercial_intent ?? ''));

            if ($intent === null && $item->product?->is_service) {
                $intent = CommercialItemIntent::Service;
            }

            if ($documentType === CommercialDocumentType::Rental && $intent !== CommercialItemIntent::Service) {
                $intent = CommercialItemIntent::Rental;
            }

            $description = $item->description ?? $item->product?->name ?? '—';
            $destino = $intent?->label() ?? '';

            if ($intent === CommercialItemIntent::Rental && ! str_contains($description, CommercialItemIntent::Rental->label())) {
                $description = $description === '—'
                    ? CommercialItemIntent::Rental->label()
                    : $description.' ('.$destino.')';
            }

            return [
                'codigo' => $item->product?->sku ?? '',
                'descricao' => $description,
                'destino' => $destino,
                'unidade' => $item->product?->unit ?? '',
                'quantidade' => $item->quantity,
                'valor_unitario' => $item->unit_price,
                'desconto' => $item->discount,
                'total' => $item->total,
            ];
        })->values()->all();
    }
}
