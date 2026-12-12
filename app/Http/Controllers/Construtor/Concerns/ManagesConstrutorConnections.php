<?php

namespace App\Http\Controllers\Construtor\Concerns;

use App\Models\ConstrutorConnection;
use App\Support\Http\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait ManagesConstrutorConnections
{
    /**
     * @return array{connections: mixed|null, connectionFilters: array<string, mixed>|null}
     */
    protected function connectionsContext(Request $request): array
    {
        if ($request->input('_modal') !== 'connections') {
            return [
                'connections' => null,
                'connectionFilters' => null,
            ];
        }

        abort_unless(Auth::user()?->can('construtor.connections.manage'), 403);

        $query = ConstrutorConnection::query();
        $sortable = ['name', 'base_url', 'auth_type', 'is_active', 'created_at'];
        $sort = $request->string('connection_sort')->toString();
        $direction = $request->string('connection_direction')->lower()->toString() === 'asc' ? 'asc' : 'desc';

        if ($sort === '' || ! in_array($sort, $sortable, true)) {
            $sort = 'created_at';
            $direction = 'desc';
        }

        if ($search = trim($request->string('connection_search')->toString())) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('base_url', 'like', "%{$search}%");
            });
        }

        $query->orderBy($sort, $direction);

        $perPageRequest = Request::create('/', 'GET', [
            'per_page' => $request->input('connection_per_page'),
        ]);
        $perPage = ListQuery::resolvePerPage($perPageRequest);
        $page = max(1, $request->integer('connection_page', 1));

        $connections = $query
            ->paginate($perPage, ['*'], 'connection_page', $page)
            ->withQueryString()
            ->through(fn (ConstrutorConnection $connection) => $this->toConnectionListRow($connection));

        return [
            'connections' => $connections,
            'connectionFilters' => [
                'search' => $request->input('connection_search'),
                'sort' => $sort,
                'direction' => $direction,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function toConnectionListRow(ConstrutorConnection $connection): array
    {
        return [
            'id' => $connection->id,
            'name' => $connection->name,
            'description' => $connection->description,
            'base_url' => $connection->base_url,
            'auth_type' => $connection->auth_type,
            'allowed_operations' => $connection->allowed_operations,
            'timeout_seconds' => $connection->timeout_seconds,
            'is_active' => $connection->is_active,
            'created_at' => $connection->created_at,
        ];
    }

    protected function redirectToConnectionsOverlay(string $message): RedirectResponse
    {
        return redirect()
            ->route('construtor.index')
            ->with('workspace_modal', [
                'type' => 'connections',
                'recordId' => null,
                'data' => [],
            ])
            ->with('success', $message);
    }
}
