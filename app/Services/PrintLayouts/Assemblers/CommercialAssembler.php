<?php

namespace App\Services\PrintLayouts\Assemblers;

use App\Enums\CommercialDocumentType;
use App\Enums\ServiceOrderPriority;
use App\Models\CommercialDocument;
use App\Models\ContractTemplate;
use App\Services\Commercial\RentalCustomerSnapshotService;
use App\Services\PrintLayouts\PrintLayoutPlaceholderResolver;

class CommercialAssembler extends BasePrintAssembler
{
    /**
     * @return array<string, mixed>
     */
    public function fromDocument(CommercialDocument $document): array
    {
        $document->loadMissing([
            'branch',
            'warehouse',
            'salesChannel',
            'items.product',
            'parties.partner.addresses',
        ]);

        $customer = $document->parties->first(fn ($party) => in_array($party->role, ['customer', 'client'], true))?->partner;
        $salesperson = $document->parties->first(fn ($party) => $party->role === 'salesperson')?->partner;

        $data = $this->baseContext($document->branch, $customer);

        // QA2-COM-071 (RN-COM-01): locação aprovada imprime o cliente do snapshot, não o cadastro atual.
        $snapshot = RentalCustomerSnapshotService::snapshotFrom($document);

        if ($snapshot !== null) {
            $data['parceiro'] = $this->partnerFromSnapshot($snapshot, $data['parceiro']);
        }

        $data['documento'] = [
            'numero' => $document->number ?? (string) $document->id,
            'tipo' => $this->commercialTypeLabel($document->type),
            'status' => (string) ($document->status ?? ''),
            'emissao' => $this->date($document->issue_date),
            'validade' => $this->date($document->valid_until),
            'inicio' => $this->date($document->start_date),
            'fim' => $this->date($document->end_date),
            'observacoes' => $document->notes ?? '',
            'deposito' => $document->warehouse?->name ?? '',
            'canal' => $document->salesChannel?->name ?? '',
            'processo_publico' => $document->public_process_number ?? '',
            'contrato_publico' => $document->public_contract_number ?? '',
            'empenho' => $document->commitment_number ?? '',
            'pedido_compra' => $document->purchase_order_number ?? '',
        ];

        $data['vendedor'] = [
            'nome' => $salesperson?->name ?? '',
            'documento' => $salesperson?->document ?? '',
            'email' => $salesperson?->email ?? '',
            'telefone' => $salesperson?->phone ?? '',
        ];

        $data['totais'] = [
            'subtotal' => $this->money($document->subtotal),
            'desconto' => $this->money($document->discount),
            'frete' => $this->money($document->freight_amount),
            'total' => $this->money($document->total),
        ];

        if ($document->type === CommercialDocumentType::ServiceOrder) {
            $data = $this->appendServiceOrderContext($document, $data);
        }

        $data['items'] = $this->mapCommercialItems($document->items, $document->type);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    private function partnerFromSnapshot(array $snapshot, array $current): array
    {
        $address = is_array($snapshot['address'] ?? null) ? $snapshot['address'] : [];

        return array_merge($current, [
            'nome' => (string) ($snapshot['name'] ?? ''),
            'razao' => (string) ($snapshot['legal_name'] ?? $snapshot['name'] ?? ''),
            'fantasia' => (string) ($snapshot['trade_name'] ?? ''),
            'documento' => $this->displayDocument($snapshot['document'] ?? null),
            'ie' => (string) ($snapshot['state_registration'] ?? ''),
            'email' => (string) ($snapshot['email'] ?? ''),
            'telefone' => $this->displayPhone($snapshot['phone'] ?? null),
            'endereco' => $address === [] ? '' : $this->formatAddress([
                'street' => $address['street'] ?? null,
                'number' => $address['number'] ?? null,
                'complement' => $address['complement'] ?? null,
                'neighborhood' => $address['neighborhood'] ?? null,
                'city' => $address['city'] ?? null,
                'state' => $address['state'] ?? null,
                'zip' => $address['zip_code'] ?? null,
            ]),
            'logradouro' => (string) ($address['street'] ?? ''),
            'numero' => (string) ($address['number'] ?? ''),
            'complemento' => (string) ($address['complement'] ?? ''),
            'bairro' => (string) ($address['neighborhood'] ?? ''),
            'cidade' => (string) ($address['city'] ?? ''),
            'uf' => (string) ($address['state'] ?? ''),
            'cep' => $this->displayCep($address['zip_code'] ?? null),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function appendServiceOrderContext(CommercialDocument $document, array $data): array
    {
        $technicians = $document->parties
            ->filter(fn ($party) => $party->role === 'technician')
            ->map(fn ($party) => $party->partner?->name)
            ->filter()
            ->values()
            ->all();

        $equipments = collect($document->metadata['equipments'] ?? [])
            ->map(function (array $equipment) {
                $parts = array_filter([
                    $equipment['name'] ?? null,
                    $equipment['brand'] ?? null,
                    $equipment['model'] ?? null,
                    $equipment['serial'] ?? null,
                ]);

                return implode(' · ', $parts);
            })
            ->filter()
            ->values()
            ->all();

        $reports = collect($document->metadata['equipments'] ?? [])
            ->pluck('report')
            ->filter()
            ->values()
            ->all();

        $laborTotal = $document->items
            ->filter(fn ($item) => $item->product?->is_service)
            ->sum(fn ($item) => (float) $item->total);
        $partsTotal = $document->items
            ->filter(fn ($item) => ! $item->product?->is_service)
            ->sum(fn ($item) => (float) $item->total);

        $priority = $document->priority instanceof ServiceOrderPriority
            ? $document->priority
            : ServiceOrderPriority::tryFrom((string) ($document->priority ?? ''));

        $data['os'] = [
            'prioridade' => $priority?->label() ?? '',
            'entrada' => $document->entry_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') ?? '—',
            'saida' => $document->due_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') ?? '—',
            'tecnicos' => implode(', ', $technicians),
            'equipamentos' => implode("\n", $equipments),
            'laudo' => implode("\n\n", $reports),
        ];

        $data['totais'] = array_merge($data['totais'], [
            'mao_obra' => $this->money($laborTotal),
            'pecas' => $this->money($partsTotal),
            'outros' => $this->money($document->other_amount),
        ]);

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function fromContract(CommercialDocument $document, ?ContractTemplate $template = null): array
    {
        $data = $this->fromDocument($document);

        $clauses = $template?->content ?? '';
        $resolver = app(PrintLayoutPlaceholderResolver::class);
        $data['contrato'] = [
            'clausulas' => $resolver->resolveString($clauses, $data),
            'inicio' => $this->date($document->start_date),
            'fim' => $this->date($document->end_date),
        ];

        return $data;
    }
}
