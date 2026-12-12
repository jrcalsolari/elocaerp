<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Enums\CommercialDocumentType;
use App\Enums\TicketCategory;
use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\CommercialDocument;
use App\Services\Field\FieldModuleRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileTicketApiController extends Controller
{
    public function index(Request $request, FieldModuleRegistry $modules): JsonResponse
    {
        $this->authorize('field.visits.view');

        if (! $modules->isEnabled('service_request')) {
            return response()->json(['data' => []]);
        }

        $rows = CommercialDocument::query()
            ->with([
                'ticketDetails',
                'parties.partner:id,name',
            ])
            ->where('type', CommercialDocumentType::Ticket)
            ->whereNotIn('status', ['cancelled', 'closed'])
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get()
            ->map(function (CommercialDocument $ticket) {
                $details = $ticket->ticketDetails;
                $customer = $ticket->parties
                    ->first(fn ($party) => in_array($party->role, ['customer', 'client'], true))
                    ?->partner;
                $status = TicketStatus::tryFrom((string) $ticket->status);
                $priority = $details?->priority instanceof TicketPriority ? $details->priority : TicketPriority::tryFrom((string) $details?->priority);
                $category = $details?->category instanceof TicketCategory ? $details->category : TicketCategory::tryFrom((string) $details?->category);
                $channel = $details?->channel instanceof TicketChannel ? $details->channel : TicketChannel::tryFrom((string) $details?->channel);
                $subject = is_array($ticket->metadata) ? ($ticket->metadata['subject'] ?? null) : null;

                return [
                    'id' => $ticket->id,
                    'number' => $ticket->number,
                    'status' => $ticket->status,
                    'status_label' => $status?->label() ?? $ticket->status,
                    'subject' => $subject ?: null,
                    'description' => $ticket->notes,
                    'customer_name' => $customer?->name ?? $details?->requester_name,
                    'requester_email' => $details?->requester_email,
                    'priority' => $priority?->value,
                    'priority_label' => $priority?->label(),
                    'category' => $category?->value,
                    'category_label' => $category?->label(),
                    'channel' => $channel?->value,
                    'channel_label' => $channel?->label(),
                    'updated_at' => $ticket->updated_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }
}
