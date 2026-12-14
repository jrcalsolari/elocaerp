<?php

namespace App\Http\Controllers\Api;

use App\Enums\CommercialDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Commercial\StoreCommercialDocumentRequest;
use App\Http\Requests\Operation\StoreTicketRequest;
use App\Http\Resources\Api\V1\CommercialDocumentResource;
use App\Models\CommercialDocument;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Commercial\QuotationService;
use App\Services\Commercial\RentalService;
use App\Services\Operation\SaleNfeDanfeDeliveryService;
use App\Services\Operation\SaleService;
use App\Services\Operation\TicketService;
use App\Support\Api\Concerns\ResolvesApiPagination;
use App\Support\Http\HandlesModelCancellation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class CommercialDocumentApiController extends Controller
{
    use HandlesModelCancellation;
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CommercialDocument::class);

        $validated = $request->validate([
            'type' => ['sometimes', 'nullable', Rule::enum(CommercialDocumentType::class)],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'issue_date_from' => ['sometimes', 'nullable', 'date'],
            'issue_date_to' => ['sometimes', 'nullable', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = CommercialDocument::query()->with(['items', 'parties.partner:id,name,document']);

        if (filled($validated['type'] ?? null)) {
            $query->where('type', $validated['type']);
        }

        if (filled($validated['status'] ?? null)) {
            $query->where('status', $validated['status']);
        }

        if (filled($validated['number'] ?? null)) {
            $query->where('number', 'like', '%'.$validated['number'].'%');
        }

        if (filled($validated['issue_date_from'] ?? null)) {
            $query->whereDate('issue_date', '>=', $validated['issue_date_from']);
        }

        if (filled($validated['issue_date_to'] ?? null)) {
            $query->whereDate('issue_date', '<=', $validated['issue_date_to']);
        }

        $this->applySearchFilter(
            $query,
            $validated['q'] ?? null,
            ['number', 'notes', 'internal_notes'],
        );

        $this->applyApiListSort(
            $request,
            $query,
            ['number', 'status', 'total', 'issue_date', 'created_at'],
            'created_at',
            'desc',
        );

        return CommercialDocumentResource::collection(
            $query->paginate($this->apiPerPage($request, 15)),
        );
    }

    public function show(CommercialDocument $commercialDocument): CommercialDocumentResource
    {
        $this->authorize('view', $commercialDocument);

        return new CommercialDocumentResource($commercialDocument->load(['items.product', 'parties.partner', 'commitments']));
    }

    public function nfeDanfe(CommercialDocument $commercialDocument, SaleNfeDanfeDeliveryService $delivery): SymfonyResponse
    {
        $this->authorize('view', $commercialDocument);

        return $delivery->danfeResponse($commercialDocument);
    }

    public function nfeDownload(CommercialDocument $commercialDocument, SaleNfeDanfeDeliveryService $delivery): SymfonyResponse
    {
        $this->authorize('view', $commercialDocument);

        return $delivery->xmlResponse($commercialDocument);
    }

    public function store(
        Request $request,
        QuotationService $quotations,
        RentalService $rentals,
        SaleService $sales,
        TicketService $tickets,
    ): JsonResponse {
        $type = CommercialDocumentType::tryFrom((string) $request->input('type', CommercialDocumentType::Quotation->value))
            ?? CommercialDocumentType::Quotation;

        $document = match ($type) {
            CommercialDocumentType::Quotation => $this->storeQuotation($request, $quotations),
            CommercialDocumentType::Ticket => $this->storeTicket($request, $tickets),
            CommercialDocumentType::Rental => $this->storeRental($request, $rentals),
            CommercialDocumentType::Sale => $this->storeSale($request, $sales),
            default => abort(422, 'Tipo de documento não disponível nesta API.'),
        };

        return (new CommercialDocumentResource($document->load(['items', 'parties', 'commitments'])))
            ->response()
            ->setStatusCode(201);
    }

    private function storeQuotation(Request $request, QuotationService $quotations): CommercialDocument
    {
        $form = StoreCommercialDocumentRequest::createFrom($request);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->validateResolved();

        $this->authorize('create', CommercialDocument::class);

        return $quotations->create($form->validated());
    }

    private function storeTicket(Request $request, TicketService $tickets): CommercialDocument
    {
        $form = StoreTicketRequest::createFrom($request);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->validateResolved();

        $this->authorize('create', CommercialDocument::class);

        return $tickets->create($form->validated());
    }

    private function storeRental(Request $request, RentalService $rentals): CommercialDocument
    {
        $form = StoreCommercialDocumentRequest::createFrom($request);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->validateResolved();

        $this->authorize('create', CommercialDocument::class);

        return $rentals->create($form->validated());
    }

    private function storeSale(Request $request, SaleService $sales): CommercialDocument
    {
        $form = StoreCommercialDocumentRequest::createFrom($request);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->validateResolved();

        $this->authorize('create', CommercialDocument::class);

        try {
            return $sales->create($form->validated());
        } catch (InvalidArgumentException $exception) {
            // RN-AUD-06 (QA2-COM-051): a recusa da venda (bem comprometido, estoque) é 422 com a mensagem, como na tela.
            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        }
    }

    public function update(Request $request, CommercialDocument $commercialDocument): CommercialDocumentResource
    {
        $this->authorize('update', $commercialDocument);

        $validated = $request->validate([
            'notes' => ['sometimes', 'nullable', 'string'],
            'internal_notes' => ['sometimes', 'nullable', 'string'],
            'valid_until' => ['sometimes', 'nullable', 'date'],
            'issue_date' => ['sometimes', 'nullable', 'date'],
        ]);

        $commercialDocument->update($validated);

        return new CommercialDocumentResource($commercialDocument->fresh(['items', 'parties.partner:id,name,document']));
    }

    public function destroy(Request $request, CommercialDocument $commercialDocument): JsonResponse
    {
        $this->authorize('delete', $commercialDocument);

        // RN-AUD-05/06 (QA2-COM-025/055): a API exige o mesmo motivo que a tela para cancelar documento com efeito.
        $validated = $request->validate([
            'reason' => [app(EntityCancellationService::class)->requiresReason($commercialDocument) ? 'required' : 'nullable', 'string', 'min:3', 'max:1000'],
        ], [
            'reason.required' => $commercialDocument->type === CommercialDocumentType::Rental
                ? 'Informe o motivo do cancelamento da locação.'
                : 'Informe o motivo do cancelamento.',
            'reason.min' => 'Descreva o motivo do cancelamento com pelo menos 3 caracteres.',
        ], [
            // QA2-X-011: mensagens com o nome do campo em português, como na rota da tela.
            'reason' => 'motivo do cancelamento',
        ]);

        return $this->cancelModelJson($commercialDocument, reason: $validated['reason'] ?? null);
    }
}
