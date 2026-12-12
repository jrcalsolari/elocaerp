<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Enums\CommercialDocumentType;
use App\Http\Controllers\Controller;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Services\Field\FieldMobileQuotationMailService;
use App\Services\Field\FieldMobileQuotationService;
use App\Services\Field\FieldTechnicianResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FieldMobileQuotationApiController extends Controller
{
    public function index(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['data' => []]);
        }

        $documentIds = FieldVisit::query()
            ->where('responsible_technician_id', $technician->id)
            ->whereNotNull('commercial_document_id')
            ->pluck('commercial_document_id');

        $rows = CommercialDocument::query()
            ->with(['items.product:id,name,sku', 'parent.parties.partner:id,name'])
            ->where('type', CommercialDocumentType::Quotation)
            ->whereIn('parent_id', $documentIds)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(function (CommercialDocument $quotation) {
                $customer = $quotation->parent?->parties
                    ->first(fn ($party) => in_array($party->role, ['customer', 'client'], true))
                    ?->partner;
                $items = $quotation->items->map(fn ($item) => [
                    'name' => $item->product?->name ?? 'Item',
                    'sku' => $item->product?->sku,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'total' => (float) $item->total,
                ])->values();

                return [
                    'id' => $quotation->id,
                    'number' => $quotation->number,
                    'status' => $quotation->status,
                    'title' => $quotation->notes,
                    'total' => (float) $quotation->total > 0 ? (float) $quotation->total : (float) $items->sum('total'),
                    'customer_name' => $customer?->name,
                    'items' => $items,
                    'created_at' => $quotation->created_at?->toIso8601String(),
                ];
            })
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function store(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldMobileQuotationService $quotations,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'product_id' => ['required', 'uuid', Rule::exists('products', 'id')],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'title' => ['nullable', 'string', 'max:255'],
        ]);

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json(['message' => 'Técnico não vinculado.'], 422);
        }

        $visit = FieldVisit::query()->findOrFail($data['field_visit_id']);
        $doc = $quotations->createForVisit($technician, $visit, $data, $data['title'] ?? null);

        return response()->json(['data' => $doc], 201);
    }

    public function send(
        Request $request,
        CommercialDocument $quotation,
        FieldMobileQuotationMailService $mail,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        if ($quotation->type !== CommercialDocumentType::Quotation) {
            return response()->json(['message' => 'Documento inválido.'], 422);
        }

        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $email = $data['email'] ?? null;
        if ($email === null) {
            $visit = FieldVisit::query()
                ->where('commercial_document_id', $quotation->parent_id)
                ->orderByDesc('scheduled_at')
                ->first();
            if ($visit !== null) {
                $email = $mail->resolveClientEmail($visit);
            }
        }

        if ($email === null) {
            return response()->json(['message' => 'Informe um e-mail do cliente.'], 422);
        }

        $mail->sendForQuotation($quotation, $email);

        return response()->json(['message' => 'Orçamento enfileirado para envio.', 'email' => $email]);
    }
}
