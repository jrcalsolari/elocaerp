<?php

namespace App\Models;

use App\Enums\ConstrutorPageStatus;
use App\Enums\ConstrutorRenderMode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ConstrutorPage extends Model
{
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'icon',
        'schema',
        'render_mode',
        'status',
        'menu_section',
        'menu_label',
        'required_permissions',
        'published_version_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'schema' => 'array',
            'required_permissions' => 'array',
            'status' => ConstrutorPageStatus::class,
            'render_mode' => ConstrutorRenderMode::class,
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ConstrutorPageVersion::class, 'page_id');
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(ConstrutorPageVersion::class, 'published_version_id');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(ConstrutorConversation::class, 'page_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ConstrutorPageFile::class, 'page_id');
    }

    public function schemaTables(): HasMany
    {
        return $this->hasMany(ConstrutorSchemaTable::class, 'created_by_page_id');
    }

    public function isCodegen(): bool
    {
        return $this->render_mode === ConstrutorRenderMode::Codegen;
    }

    public function primaryEntrypoint(): string
    {
        return 'pages/'.$this->id.'/'.config('construtor.codegen.entry_file', 'Page.tsx');
    }

    public function isPublished(): bool
    {
        return $this->status === ConstrutorPageStatus::Published;
    }
}
