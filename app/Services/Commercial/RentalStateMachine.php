<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\StatusDefinition;
use App\Services\Notifications\DomainNotificationDispatcher;
use InvalidArgumentException;

class RentalStateMachine
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'draft' => ['negotiation', 'pending', 'approved', 'cancelled'],
        'negotiation' => ['pending', 'approved', 'cancelled'],
        'pending' => ['approved', 'cancelled'],
        'approved' => ['draft', 'pending_signature', 'partially_shipped', 'active', 'cancelled'],
        'pending_signature' => ['signed', 'partially_shipped', 'active', 'cancelled'],
        'signed' => ['reserved', 'partially_shipped', 'active', 'cancelled'],
        'reserved' => ['in_preparation', 'partially_shipped', 'active', 'cancelled'],
        'in_preparation' => ['partially_shipped', 'active', 'cancelled'],
        'partially_shipped' => ['active', 'cancelled'],
        'active' => ['partially_returned', 'renewing', 'completed', 'cancelled'],
        'partially_returned' => ['completed', 'cancelled'],
        'renewing' => ['active', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
        'reversed' => [],
    ];

    public function transition(CommercialDocument $document, string $to): CommercialDocument
    {
        if ($document->type !== CommercialDocumentType::Rental) {
            throw new InvalidArgumentException('Máquina de estados de locação aplicável apenas a type=rental.');
        }

        $from = $document->status instanceof CommercialDocumentStatus
            ? $document->status->value
            : (string) $document->status;

        if ($from === $to) {
            return $document;
        }

        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw new InvalidArgumentException("Transição inválida: {$from} → {$to}");
        }

        $document->update(['status' => $to]);

        app(DomainNotificationDispatcher::class)
            ->rentalStatusChanged($document->fresh(), $to);

        activity()
            ->performedOn($document)
            ->withProperties(['from' => $from, 'to' => $to])
            ->log('Status da locação alterado');

        return $document->fresh();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function availableTransitions(CommercialDocument $document): array
    {
        $current = $document->status instanceof CommercialDocumentStatus
            ? $document->status->value
            : (string) $document->status;

        return collect(self::TRANSITIONS[$current] ?? [])
            ->reject(fn (string $status) => in_array($status, [
                'cancelled',
                'partially_shipped',
                'active',
                'partially_returned',
            ], true))
            ->map(fn (string $status) => [
                'value' => $status,
                'label' => self::actionLabel($status),
            ])
            ->values()
            ->all();
    }

    public static function actionLabel(string $status): string
    {
        return match ($status) {
            'negotiation' => 'Iniciar negociação',
            'pending' => 'Enviar para aprovação',
            'approved' => 'Aprovar',
            'draft' => 'Reabrir',
            'pending_signature' => 'Enviar para assinatura',
            'signed' => 'Marcar assinada',
            'reserved' => 'Reservar',
            'in_preparation' => 'Iniciar preparação',
            'partially_shipped' => 'Registrar envio parcial',
            'active' => 'Ativar',
            'partially_returned' => 'Registrar retorno parcial',
            'renewing' => 'Renovar',
            'completed' => 'Encerrar',
            'cancelled' => 'Cancelar',
            default => str_replace('_', ' ', $status),
        };
    }

    /**
     * Nome da situação como cadastrado em Status (entidade Locação); o nome padrão só vale
     * quando o tenant não tem a chave cadastrada.
     */
    public static function statusLabel(string $status): string
    {
        $registered = $status === '' ? null : StatusDefinition::query()
            ->where('entity_type', EntityType::Rental->value)
            ->where('key', $status)
            ->value('label');

        return $registered !== null && $registered !== '' ? (string) $registered : self::defaultStatusLabel($status);
    }

    private static function defaultStatusLabel(string $status): string
    {
        return match ($status) {
            'draft' => 'Rascunho',
            'negotiation' => 'Em negociação',
            'pending' => 'Aguardando aprovação',
            'approved' => 'Aprovada',
            'pending_signature' => 'Aguardando assinatura',
            'signed' => 'Assinada',
            'reserved' => 'Reservada',
            'in_preparation' => 'Em preparação',
            'partially_shipped' => 'Parcialmente enviada',
            'active' => 'Ativa',
            'partially_returned' => 'Parcialmente retornada',
            'renewing' => 'Em renovação',
            'completed' => 'Encerrada',
            'cancelled' => 'Cancelada',
            'reversed' => 'Estornada',
            default => str_replace('_', ' ', $status),
        };
    }

    /**
     * Situações em que a locação ainda pode receber envio físico.
     *
     * @return list<string>
     */
    public static function shippableStatuses(): array
    {
        return [
            'approved',
            'pending_signature',
            'signed',
            'reserved',
            'in_preparation',
            'partially_shipped',
            'active',
            'renewing',
        ];
    }

    /**
     * Situações em que o contrato pode ser vinculado a ordem de serviço (com ou sem envio).
     *
     * @return list<string>
     */
    public static function serviceOrderLinkableStatuses(): array
    {
        return [
            'approved',
            'pending_signature',
            'signed',
            'reserved',
            'in_preparation',
            'partially_shipped',
            'active',
            'partially_returned',
            'renewing',
        ];
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function statusCatalog(): array
    {
        $statuses = array_unique(array_merge(
            array_keys(self::TRANSITIONS),
            ...array_values(self::TRANSITIONS),
        ));

        return collect($statuses)
            ->sort()
            ->map(fn (string $status) => [
                'id' => $status,
                'name' => self::defaultStatusLabel($status),
            ])
            ->values()
            ->all();
    }
}
