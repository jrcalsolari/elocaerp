<?php

namespace App\Models\Concerns;

use App\Models\Attachment;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;

trait HasAttachments
{
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function attachmentsIn(string $collection): MorphMany
    {
        return $this->attachments()->where('collection', $collection);
    }

    public static function bootHasAttachments(): void
    {
        static::deleting(function ($model) {
            $model->attachments()->get()->each(function (Attachment $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->path);
                $attachment->delete();
            });
        });
    }
}
