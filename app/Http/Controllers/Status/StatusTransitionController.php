<?php

namespace App\Http\Controllers\Status;

use App\Http\Controllers\Controller;
use App\Http\Requests\Status\TransitionStatusRequest;
use App\Services\Status\StatusWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;

class StatusTransitionController extends Controller
{
    public function __construct(private readonly StatusWorkflowService $workflow) {}

    /**
     * Executa a mudança de situação. Com o cabeçalho Idempotency-Key, um reenvio do mesmo pedido
     * (duplo clique, nova tentativa do app de campo) não executa a transição de novo.
     */
    public function store(TransitionStatusRequest $request): RedirectResponse
    {
        $idempotencyKey = $request->header('Idempotency-Key');
        $cacheKey = $idempotencyKey ? 'status-transition:'.tenant('id').':'.sha1($idempotencyKey) : null;

        if ($cacheKey !== null && Cache::has($cacheKey)) {
            return back()->with('success', 'Situação alterada.');
        }

        $record = $this->workflow->transition($request->record(), (string) $request->input('to'), [
            'comment' => $request->input('comment'),
            'fields' => (array) $request->input('fields', []),
            'transition_id' => $request->input('transition_id'),
        ]);

        if ($cacheKey !== null) {
            Cache::put($cacheKey, (string) $record->getKey(), now()->addDay());
        }

        $label = $record->situation()?->label;

        return back()->with('success', $label ? "Situação alterada para \"{$label}\"." : 'Situação alterada.');
    }
}
