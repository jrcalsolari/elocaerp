<?php

namespace App\Http\Controllers\Construtor;

use App\Construtor\Runtime\RuntimeExecutor;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ConstrutorRuntimeController extends Controller
{
    public function query(Request $request, RuntimeExecutor $runtime): JsonResponse
    {
        abort_unless(Auth::user()?->can('construtor.use'), 403);

        $validated = $request->validate([
            'operation' => ['required', 'string'],
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.aggregate' => ['nullable', 'array'],
            'params.aggregate.type' => ['nullable', 'string', 'in:count,sum'],
            'params.aggregate.field' => ['nullable', 'string'],
            'context' => ['nullable', 'array'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        try {
            $result = $runtime->query(
                Auth::user(),
                $validated['operation'],
                $validated['filters'] ?? [],
                $validated['params'] ?? [],
                $validated['context'] ?? [],
                $validated['page'] ?? 1,
                $validated['per_page'] ?? 15,
            );
        } catch (AuthorizationException) {
            return response()->json([
                'message' => 'Você não possui permissão para visualizar essas informações.',
            ], 403);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => 'Não foi possível carregar os dados desta tela.',
            ], 422);
        }

        return response()->json($result);
    }

    public function action(Request $request, RuntimeExecutor $runtime): JsonResponse
    {
        abort_unless(Auth::user()?->can('construtor.use'), 403);

        $validated = $request->validate([
            'operation' => ['required', 'string'],
            'params' => ['nullable', 'array'],
            'context' => ['nullable', 'array'],
        ]);

        try {
            $result = $runtime->action(
                Auth::user(),
                $validated['operation'],
                $validated['params'] ?? [],
                $validated['context'] ?? [],
            );
        } catch (AuthorizationException) {
            return response()->json([
                'message' => 'Você não possui permissão para executar esta ação.',
            ], 403);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => 'Não foi possível executar a ação solicitada.',
            ], 422);
        }

        return response()->json($result);
    }
}
