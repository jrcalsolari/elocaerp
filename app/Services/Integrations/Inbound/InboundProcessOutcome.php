<?php

namespace App\Services\Integrations\Inbound;

use App\Enums\InboundWebhookDeliveryStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Resultado do processamento (ou da simulação) de um evento.
 */
final class InboundProcessOutcome
{
    /**
     * @param  list<array<string, mixed>>  $records
     * @param  array<string, list<string>>  $errors
     * @param  array<string, mixed>  $preview
     * @param  list<array<string, mixed>>  $actions  resultado de cada ação do evento, em ordem
     */
    public function __construct(
        public InboundWebhookDeliveryStatus $status,
        public ?string $message = null,
        public array $records = [],
        public array $errors = [],
        public array $preview = [],
        public ?Model $subject = null,
        public bool $retryable = false,
        public array $actions = [],
    ) {}

    /**
     * Resumo das ações para o log (sem dados mapeados).
     *
     * @return list<array{key: string, name: string, status: string, message: ?string, rolled_back: bool}>
     */
    public function actionsRun(): array
    {
        return array_map(fn (array $action) => [
            'key' => $action['key'],
            'name' => $action['name'],
            'status' => $action['status'],
            'message' => $action['message'],
            'rolled_back' => (bool) ($action['rolled_back'] ?? false),
        ], $this->actions);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'message' => $this->message,
            'records' => $this->records,
            'errors' => $this->errors,
            'preview' => $this->preview,
            'actions' => $this->actions,
        ];
    }
}
