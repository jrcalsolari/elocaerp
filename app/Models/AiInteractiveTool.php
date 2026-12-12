<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ferramenta interativa salva a partir do copiloto ("Criar ferramenta"). A definição é declarativa e é
 * validada de novo no servidor a cada abertura; consultas rodam com as permissões de quem abre.
 */
class AiInteractiveTool extends Model
{
    use SoftDeletes;

    public const VISIBILITY_PRIVATE = 'private';

    public const VISIBILITY_COMPANY = 'company';

    protected $fillable = [
        'name',
        'description',
        'spec',
        'owner_user_id',
        'visibility',
        'source_conversation_id',
    ];

    protected function casts(): array
    {
        return [
            'spec' => 'array',
        ];
    }

    /**
     * Ferramentas que o usuário pode abrir: as dele e as compartilhadas com a empresa.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $inner) => $inner
            ->where('owner_user_id', $user->id)
            ->orWhere('visibility', self::VISIBILITY_COMPANY));
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_user_id === $user->id;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function sourceConversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'source_conversation_id');
    }
}
