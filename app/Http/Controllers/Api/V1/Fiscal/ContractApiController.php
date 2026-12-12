<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Enums\CommercialDocumentType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CommercialDocumentResource;
use App\Models\CommercialDocument;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContractApiController extends Controller
{
    use ResolvesApiPagination;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CommercialDocument::class);

        $query = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Rental)
            ->with(['items', 'parties.partner:id,name,document'])
            ->latest();

        if (filled($request->string('status')->toString())) {
            $query->where('status', $request->string('status')->toString());
        }

        return CommercialDocumentResource::collection(
            $query->paginate($this->apiPerPage($request)),
        );
    }

    public function show(CommercialDocument $commercialDocument): CommercialDocumentResource
    {
        abort_unless($commercialDocument->type === CommercialDocumentType::Rental, 404);
        $this->authorize('view', $commercialDocument);

        return new CommercialDocumentResource($commercialDocument->load(['items', 'parties.partner:id,name,document']));
    }
}
