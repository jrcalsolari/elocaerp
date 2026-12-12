<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\User;
use App\Services\Organization\CompanyLogoService;
use App\Services\Organization\TenantSettingService;
use App\Services\Platform\PdvSettingService;

class PdvReceiptAssembler extends BasePrintAssembler
{
    public function __construct(
        TenantSettingService $tenantSettings,
        CompanyLogoService $companyLogo,
        private readonly CommercialAssembler $commercialAssembler,
        private readonly PdvSettingService $pdvSettings,
    ) {
        parent::__construct($tenantSettings, $companyLogo);
    }

    /**
     * @return array<string, mixed>
     */
    public function fromSale(CommercialDocument $sale): array
    {
        $sale->loadMissing([
            'financialTitles.paymentMethod',
            'financialTitles.settlements.paymentMethod',
            'pdvSession.register',
        ]);

        $data = $this->commercialAssembler->fromDocument($sale);

        $data['documento']['tipo'] = 'Recibo de venda';
        $data['documento']['emissao'] = $sale->issue_date?->format('d/m/Y H:i')
            ?? now()->format('d/m/Y H:i');

        $operator = $sale->created_by
            ? User::query()->find($sale->created_by)
            : null;

        $data['pdv'] = [
            'caixa' => $sale->pdvSession?->register?->name ?? '',
            'operador' => $operator?->name ?? '',
            'rodape' => (string) ($this->pdvSettings->all()['receipt_footer_text'] ?? ''),
            'nao_fiscal' => 'Não documento fiscal',
        ];

        $data['pagamentos'] = $this->mapPayments($sale);
        $data['items'] = $this->mapThermalItems($sale);

        return $data;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mapThermalItems(CommercialDocument $sale): array
    {
        return $sale->items->map(function ($item) {
            $item->loadMissing('product');
            $name = $item->description ?? $item->product?->name ?? 'Item';
            $qty = number_format((float) $item->quantity, 2, ',', '.');
            $unit = number_format((float) $item->unit_price, 2, ',', '.');

            return [
                'codigo' => $item->product?->sku ?? '',
                'descricao' => $name."\n".$qty.' x R$ '.$unit,
                'unidade' => $item->product?->unit ?? '',
                'quantidade' => $item->quantity,
                'valor_unitario' => $item->unit_price,
                'desconto' => $item->discount,
                'total' => $item->total,
            ];
        })->values()->all();
    }

    /**
     * @return list<array{forma: string, valor: string}>
     */
    private function mapPayments(CommercialDocument $sale): array
    {
        $payments = $sale->financialTitles
            ->flatMap(function (FinancialTitle $title) {
                return $title->settlements->map(fn ($settlement) => [
                    'forma' => $settlement->paymentMethod?->name
                        ?? $title->paymentMethod?->name
                        ?? '—',
                    'valor' => $this->money((float) $settlement->amount),
                ]);
            })
            ->values()
            ->all();

        if ($payments !== []) {
            return $payments;
        }

        return $sale->financialTitles
            ->map(fn (FinancialTitle $title) => [
                'forma' => $title->paymentMethod?->name ?? '—',
                'valor' => $this->money((float) $title->amount),
            ])
            ->values()
            ->all();
    }
}
