<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiInteractiveTool;
use App\Services\Ai\AiInteractiveToolService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ferramentas criadas pelo copiloto: "Minhas ferramentas", salvar, abrir, compartilhar e remover.
 */
class AiInteractiveToolController extends Controller
{
    public function __construct(private readonly AiInteractiveToolService $tools) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['tools' => $this->tools->listFor($request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('ai.tools.create'), 403);

        $data = $request->validate([
            'conversation_id' => ['required', 'string'],
            'message_id' => ['required', 'string'],
            'block_index' => ['required', 'integer', 'min:0', 'max:20'],
        ]);

        $tool = $this->tools->saveFromConversation($request->user(), $data['conversation_id'], $data['message_id'], (int) $data['block_index']);

        return response()->json(['tool' => $this->tools->summary($tool, $request->user())], 201);
    }

    public function show(Request $request, AiInteractiveTool $tool): JsonResponse
    {
        abort_unless($tool->isOwnedBy($request->user()) || $tool->visibility === AiInteractiveTool::VISIBILITY_COMPANY, 404);

        return response()->json(['block' => $this->tools->render($tool, $request->user())]);
    }

    public function share(Request $request, AiInteractiveTool $tool): JsonResponse
    {
        abort_unless($tool->isOwnedBy($request->user()), 403);
        abort_unless($request->user()->can('ai.tools.share'), 403);

        $data = $request->validate([
            'visibility' => ['required', Rule::in([AiInteractiveTool::VISIBILITY_PRIVATE, AiInteractiveTool::VISIBILITY_COMPANY])],
        ]);

        $tool = $this->tools->setVisibility($tool, $data['visibility']);

        return response()->json(['tool' => $this->tools->summary($tool, $request->user())]);
    }

    public function destroy(Request $request, AiInteractiveTool $tool): JsonResponse
    {
        abort_unless($tool->isOwnedBy($request->user()), 403);

        $tool->delete();

        return response()->json(['deleted' => true]);
    }
}
