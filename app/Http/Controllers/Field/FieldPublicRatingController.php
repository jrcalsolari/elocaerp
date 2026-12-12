<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Services\Field\FieldVisitRatingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldPublicRatingController extends Controller
{
    public function show(string $token): Response
    {
        return Inertia::render('Field/Public/VisitRating', [
            'token' => $token,
        ]);
    }

    public function store(Request $request, string $token, FieldVisitRatingService $ratings): RedirectResponse
    {
        $data = $request->validate([
            'stars' => ['required', 'integer', 'min:1', 'max:5'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);

        $rating = $ratings->submitByToken($token, (int) $data['stars'], $data['comments'] ?? null);
        if ($rating === null) {
            return back()->withErrors(['token' => 'Link inválido ou avaliação já enviada.']);
        }

        return back()->with('success', 'Obrigado pela avaliação!');
    }
}
