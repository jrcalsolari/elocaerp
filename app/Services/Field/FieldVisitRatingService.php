<?php

namespace App\Services\Field;

use App\Models\FieldVisit;
use App\Models\FieldVisitRating;
use Illuminate\Support\Str;

class FieldVisitRatingService
{
    public function createLink(FieldVisit $visit): FieldVisitRating
    {
        return FieldVisitRating::query()->create([
            'field_visit_id' => $visit->id,
            'stars' => 0,
            'public_token' => Str::random(48),
        ]);
    }

    public function submitByToken(string $token, int $stars, ?string $comments): ?FieldVisitRating
    {
        $rating = FieldVisitRating::query()->where('public_token', $token)->first();
        if ($rating === null || $rating->submitted_at !== null) {
            return null;
        }

        $rating->update([
            'stars' => max(1, min(5, $stars)),
            'comments' => $comments,
            'submitted_at' => now(),
        ]);

        return $rating->fresh();
    }
}
