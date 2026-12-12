<?php

namespace App\Http\Controllers\Profile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\StoreApiTokenRequest;
use App\Services\Auth\SanctumTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApiTokenController extends Controller
{
    public function index(Request $request, SanctumTokenService $tokens): Response
    {
        return Inertia::render('Profile/ApiTokens', [
            'tokens' => $tokens->serializeForProfile($tokens->listFor($request->user())),
            'newToken' => session('newApiToken'),
        ]);
    }

    public function store(StoreApiTokenRequest $request, SanctumTokenService $tokens): RedirectResponse
    {
        $accessToken = $tokens->issue($request->user(), $request->validated('name'));

        return redirect()
            ->route('profile.api-tokens.index')
            ->with('newApiToken', $accessToken->plainTextToken);
    }

    public function destroy(Request $request, int $token, SanctumTokenService $tokens): RedirectResponse
    {
        abort_unless($tokens->revoke($request->user(), $token), 404);

        return redirect()
            ->route('profile.api-tokens.index')
            ->with('success', 'Token revogado com sucesso.');
    }
}
