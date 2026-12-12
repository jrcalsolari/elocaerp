<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\FiscalRejectionBootstrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FiscalRejectionAiController extends Controller
{
    public function bootstrap(Request $request, FiscalRejectionBootstrapService $service): JsonResponse
    {
        abort_unless(config('ai_assistant.fiscal_rejection_enabled', true), 404);

        $this->authorize('fiscal.documents.view');

        $validated = $request->validate([
            'fiscal_document_id' => ['required', 'uuid'],
        ]);

        $payload = $service->bootstrap(Auth::user(), $validated['fiscal_document_id']);

        return response()->json($payload);
    }
}
