<?php

namespace App\Services\Commercial;

use App\Models\CommercialDocument;
use App\Models\DocumentStatusInterval;

final class DocumentStatusIntervalRecorder
{
    public function open(CommercialDocument $document, string $status, ?string $userId = null): DocumentStatusInterval
    {
        return DocumentStatusInterval::query()->create([
            'commercial_document_id' => $document->id,
            'status' => $status,
            'entered_at' => now(),
            'entered_by_user_id' => $userId,
        ]);
    }

    public function closeOpen(CommercialDocument $document): ?DocumentStatusInterval
    {
        $open = DocumentStatusInterval::query()
            ->where('commercial_document_id', $document->id)
            ->whereNull('exited_at')
            ->first();

        if (! $open) {
            return null;
        }

        $open->update([
            'exited_at' => now(),
            'duration_seconds' => (int) $open->entered_at->diffInSeconds(now()),
        ]);

        return $open->fresh();
    }

    public function recordTransition(CommercialDocument $document, string $toStatus, ?string $userId = null): void
    {
        $this->closeOpen($document);
        $this->open($document, $toStatus, $userId);
    }
}
