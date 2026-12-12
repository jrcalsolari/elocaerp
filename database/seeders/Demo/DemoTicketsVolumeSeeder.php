<?php

namespace Database\Seeders\Demo;

use App\Enums\CommercialDocumentType;
use App\Enums\TicketCategory;
use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Services\Operation\TicketService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class DemoTicketsVolumeSeeder extends Seeder
{
    /** @var list<string> */
    private array $subjects = [
        'Betoneira parou na obra',
        'Atraso na entrega de andaimes',
        'Solicitar troca de compactador',
        'Dúvida sobre fatura do ciclo',
        'Gerador com ruído anormal',
        'Agendar retirada escoras',
        'Equipamento avariado no retorno',
        'Cobrança indevida no boleto',
        'Pedido de visita técnica',
        'Rompedor sem impacto',
    ];

    public function run(DemoConstructionRentalContext $context): void
    {
        if ($context->adminUser) {
            Auth::login($context->adminUser);
        }

        $ticketService = app(TicketService::class);
        $target = 25;
        $existing = CommercialDocument::query()->where('type', CommercialDocumentType::Ticket)->count();

        $rentals = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->whereIn('status', TicketService::ACTIVE_RENTAL_STATUSES)
            ->with('parties')
            ->get();

        $clients = $context->clients->where('status', 'active');

        $priorities = [TicketPriority::Low, TicketPriority::Medium, TicketPriority::High];
        $categories = [
            TicketCategory::EquipmentFailure,
            TicketCategory::DeliveryPickup,
            TicketCategory::Replacement,
            TicketCategory::Billing,
            TicketCategory::Question,
            TicketCategory::Visit,
        ];
        $channels = [TicketChannel::Phone, TicketChannel::Email, TicketChannel::Internal, TicketChannel::Portal];

        $i = 0;
        while ($existing < $target) {
            $rental = $rentals[$i % max(1, $rentals->count())] ?? null;
            $client = $rental
                ? Partner::query()->find($rental->parties()->whereIn('role', ['client', 'customer'])->value('partner_id'))
                : $clients[$i % max(1, $clients->count())];

            if (! $client) {
                break;
            }

            try {
                $ticketService->create([
                    'branch_id' => $rental?->branch_id ?? $context->mainBranch->id,
                    'partner_id' => $client->id,
                    'parent_id' => $rental?->id,
                    'subject' => $this->subjects[$i % count($this->subjects)],
                    'description' => 'Chamado demo Obra Fácil #'.($existing + 1).'. Cliente reportou situação em obra.',
                    'category' => $categories[$i % count($categories)]->value,
                    'priority' => $priorities[$i % count($priorities)]->value,
                    'channel' => $channels[$i % count($channels)]->value,
                    'requester_name' => $client->name,
                    'requester_email' => $client->email,
                ]);
                $existing++;
            } catch (\Throwable) {
                // locação incompatível — tenta sem parent
                try {
                    $ticketService->create([
                        'branch_id' => $context->mainBranch->id,
                        'partner_id' => $client->id,
                        'subject' => $this->subjects[$i % count($this->subjects)],
                        'description' => 'Chamado geral demo #'.($existing + 1),
                        'category' => TicketCategory::Other->value,
                        'priority' => TicketPriority::Medium->value,
                        'channel' => TicketChannel::Internal->value,
                    ]);
                    $existing++;
                } catch (\Throwable) {
                    break;
                }
            }

            $i++;
        }

        Auth::logout();
    }
}
