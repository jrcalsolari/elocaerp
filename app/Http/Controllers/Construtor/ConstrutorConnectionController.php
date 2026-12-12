<?php

namespace App\Http\Controllers\Construtor;

use App\Http\Controllers\Construtor\Concerns\ManagesConstrutorConnections;
use App\Http\Controllers\Controller;
use App\Models\ConstrutorConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ConstrutorConnectionController extends Controller
{
    use ManagesConstrutorConnections;

    public function index(): RedirectResponse
    {
        abort_unless(Auth::user()?->can('construtor.connections.manage'), 403);

        return redirect()
            ->route('construtor.index')
            ->with('workspace_modal', [
                'type' => 'connections',
                'recordId' => null,
                'data' => [],
            ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()?->can('construtor.connections.manage'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'base_url' => ['required', 'url'],
            'auth_type' => ['required', 'in:bearer,header'],
            'token' => ['nullable', 'string'],
            'header_name' => ['nullable', 'string'],
            'header_value' => ['nullable', 'string'],
            'allowed_operations' => ['required', 'array', 'min:1'],
            'allowed_operations.*.name' => ['required', 'string'],
            'allowed_operations.*.method' => ['required', 'in:GET,POST,PUT,PATCH,DELETE'],
            'allowed_operations.*.path' => ['required', 'string'],
            'allowed_operations.*.description' => ['nullable', 'string'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:60'],
        ]);

        $credentials = match ($validated['auth_type']) {
            'bearer' => ['token' => $validated['token'] ?? ''],
            default => [
                'header' => $validated['header_name'] ?? 'X-Api-Key',
                'value' => $validated['header_value'] ?? '',
            ],
        };

        ConstrutorConnection::query()->create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'base_url' => $validated['base_url'],
            'auth_type' => $validated['auth_type'],
            'credentials' => $credentials,
            'allowed_operations' => $validated['allowed_operations'],
            'timeout_seconds' => $validated['timeout_seconds'] ?? 15,
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        return $this->redirectToConnectionsOverlay('Conexão cadastrada.');
    }

    public function destroy(ConstrutorConnection $connection): RedirectResponse
    {
        abort_unless(Auth::user()?->can('construtor.connections.manage'), 403);

        $connection->delete();

        return $this->redirectToConnectionsOverlay('Conexão removida.');
    }
}
