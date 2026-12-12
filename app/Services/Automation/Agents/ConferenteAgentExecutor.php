<?php

declare(strict_types=1);

namespace App\Services\Automation\Agents;

use App\Enums\AgentAutonomy;
use App\Enums\CommercialDocumentType;
use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Enums\ActivityEvent;

final class ConferenteAgentExecutor
{
    /**
     * @return array{changed: bool, summary: string, steps: list<string>}
     */
    public function execute(Agent $agent, CommercialDocument $document, bool $dryRun = false): array
    {
        if ($agent->autonomy === AgentAutonomy::Observe) {
            return ['changed' => false, 'summary' => 'Modo só apontar: nenhuma alteração feita.', 'steps' => []];
        }

        $type = $document->type instanceof CommercialDocumentType
            ? $document->type
            : CommercialDocumentType::from((string) $document->type);

        if (! in_array($type, [CommercialDocumentType::Sale, CommercialDocumentType::Rental], true)) {
            return ['changed' => false, 'summary' => 'Documento fora do escopo do conferente.', 'steps' => []];
        }

        $steps = [];
        $changed = false;

        $carrierId = $this->resolveCarrierId($document);

        if ($type === CommercialDocumentType::Sale && ! filled($carrierId)) {
            $defaultCarrierId = $this->resolveDefaultCarrierId($document);

            if ($defaultCarrierId !== null) {
                $carrierName = Partner::query()->find($defaultCarrierId)?->name ?? 'transportadora';

                if ($dryRun) {
                    $steps[] = "(Simulação) Definiria a transportadora {$carrierName}.";
                } else {
                    DB::transaction(function () use ($document, $defaultCarrierId, $agent, $carrierName): void {
                        $document->parties()->where('role', 'carrier')->delete();
                        $document->attachParty($defaultCarrierId, 'carrier');

                        activity()
                            ->performedOn($document)
                            ->event(ActivityEvent::Updated)
                            ->withProperties([
                                'agent_id' => $agent->id,
                                'agent_name' => $agent->name,
                                'action' => "Transportadora definida: {$carrierName}.",
                            ])
                            ->log("Feito pelo {$agent->name}");
                    });
                    $steps[] = "Transportadora definida: {$carrierName}.";
                    $changed = true;
                }
            } else {
                $steps[] = 'Venda sem transportadora e sem padrão conhecido no cadastro.';
            }
        }

        if (! $changed && $steps === []) {
            return [
                'changed' => false,
                'summary' => "Documento {$document->number} conferido: nada a corrigir.",
                'steps' => ['Nenhum campo em falta identificado.'],
            ];
        }

        $label = $document->number ? "documento {$document->number}" : 'documento comercial';

        return [
            'changed' => $changed,
            'summary' => $changed
                ? "Ajustes no {$label}: ".implode(' ', $steps)
                : implode(' ', $steps),
            'steps' => $steps,
        ];
    }

    private function resolveDefaultCarrierId(CommercialDocument $document): ?string
    {
        $document->loadMissing('customer.partner');
        $customerId = $document->customer?->partner_id;

        if (! filled($customerId)) {
            return null;
        }

        $previous = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Sale)
            ->where('id', '!=', $document->id)
            ->whereHas('parties', fn ($q) => $q->where('role', 'customer')->where('partner_id', $customerId))
            ->whereHas('parties', fn ($q) => $q->where('role', 'carrier'))
            ->latest('updated_at')
            ->first();

        if ($previous === null) {
            return null;
        }

        return $this->resolveCarrierId($previous);
    }

    private function resolveCarrierId(CommercialDocument $document): ?string
    {
        $document->loadMissing('parties');

        $party = $document->parties->firstWhere('role', 'carrier');

        return $party?->partner_id;
    }
}
