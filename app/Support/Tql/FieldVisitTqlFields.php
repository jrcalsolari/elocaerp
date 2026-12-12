<?php

namespace App\Support\Tql;

class FieldVisitTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'sequence' => ['column' => 'sequence', 'kind' => 'number'],
            'serviceOrder' => ['column' => 'commercial_document_id', 'kind' => 'relation'],
            'activityType' => ['column' => 'field_activity_type_id', 'kind' => 'relation'],
            'technician' => ['column' => 'responsible_technician_id', 'kind' => 'relation'],
            'address' => ['column' => 'partner_address_id', 'kind' => 'relation'],
            'scheduled_at' => ['column' => 'scheduled_at', 'kind' => 'date'],
            'signed_at' => ['column' => 'signed_at', 'kind' => 'date'],
            'sla_dispatch_due_at' => ['column' => 'sla_dispatch_due_at', 'kind' => 'date'],
            'sla_on_site_due_at' => ['column' => 'sla_on_site_due_at', 'kind' => 'date'],
            'impediment_notes' => ['column' => 'impediment_notes', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'status' => 'Situação',
            'sequence' => 'Sequência',
            'serviceOrder' => 'Ordem de serviço',
            'activityType' => 'Tipo de atividade',
            'technician' => 'Responsável',
            'address' => 'Endereço',
            'scheduled_at' => 'Agendamento',
            'signed_at' => 'Assinado em',
            'sla_dispatch_due_at' => 'SLA despacho',
            'sla_on_site_due_at' => 'SLA no local',
            'impediment_notes' => 'Notas de impedimento',
            'created_at' => 'Cadastrado em',
        ];
    }
}
