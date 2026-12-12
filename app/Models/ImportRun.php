<?php

namespace App\Models;

use App\Enums\ImportRunPhase;
use Illuminate\Database\Eloquent\Builder;

/**
 * Uma importação de cadastro pelo assistente: arquivo no bucket temporário, de/para, simulação e resultado.
 *
 * @property string $id
 * @property string $user_id
 * @property string $entity_key
 * @property ImportRunPhase $phase
 * @property string $file_key
 * @property string $file_name
 * @property int $file_size
 * @property ?string $format
 * @property ?list<string> $sheets
 * @property ?string $sheet
 * @property int $header_row
 * @property ?list<string> $headers
 * @property ?list<list<string>> $sample
 * @property ?int $total_rows
 * @property ?string $header_signature
 * @property ?array<string, string> $column_map
 * @property ?array<string, mixed> $options
 * @property ?string $validated_hash
 * @property ?array<string, mixed> $summary
 * @property ?list<array<string, mixed>> $errors
 * @property int $error_count
 * @property int $processed_rows
 * @property ?string $message
 */
class ImportRun extends Model
{
    protected $fillable = [
        'user_id',
        'entity_key',
        'phase',
        'file_key',
        'file_name',
        'file_size',
        'format',
        'sheets',
        'sheet',
        'header_row',
        'headers',
        'sample',
        'total_rows',
        'header_signature',
        'column_map',
        'options',
        'validated_hash',
        'summary',
        'errors',
        'error_count',
        'processed_rows',
        'message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'phase' => ImportRunPhase::class,
            'sheets' => 'array',
            'headers' => 'array',
            'sample' => 'array',
            'column_map' => 'array',
            'options' => 'array',
            'summary' => 'array',
            'errors' => 'array',
            'file_size' => 'integer',
            'header_row' => 'integer',
            'total_rows' => 'integer',
            'error_count' => 'integer',
            'processed_rows' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<ImportRun>  $query
     */
    public function scopeOwnedBy(Builder $query, User $user): void
    {
        $query->where('user_id', $user->getKey());
    }

    /**
     * Hash do de/para + regras: a importação só roda sobre a mesma configuração simulada.
     */
    public function configurationHash(): string
    {
        return hash('sha256', (string) json_encode([
            $this->sheet,
            $this->header_row,
            $this->column_map,
            $this->options,
        ]));
    }
}
