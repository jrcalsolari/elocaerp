<?php

namespace Database\Seeders;

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use App\Services\Status\StatusWorkflowProvisioner;
use Illuminate\Database\Seeder;

class StatusDefinitionSeeder extends Seeder
{
    /**
     * Catálogo de situações por módulo (RF-ERP-23 / RF-GC-26).
     * sort_order < 10 = opções do formulário de criação; >= 10 = só listagem/workflow.
     */
    public function run(): void
    {
        foreach ($this->catalog() as $entityType => $statuses) {
            foreach ($statuses as $status) {
                StatusDefinition::query()->updateOrCreate(
                    [
                        'entity_type' => $entityType,
                        'key' => $status['key'],
                    ],
                    array_merge([
                        'is_active' => true,
                        'is_default' => false,
                        'affects_stock' => false,
                        'affects_financial' => false,
                        'blocks_editing' => false,
                        'show_in_listing' => true,
                    ], $status),
                );
            }
        }

        /**
         * Liga cada situação ao estado base do módulo (App\Support\Status\Modules), cria as que faltam,
         * define inicial/padrão por base e semeia o workflow (transições) do sistema.
         */
        app(StatusWorkflowProvisioner::class)->provision();
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function catalog(): array
    {
        return [
            EntityType::Partner->value => [
                ['key' => 'active', 'label' => 'Ativo', 'color' => 'green', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'inactive', 'label' => 'Inativo', 'color' => 'gray', 'sort_order' => 2],
            ],
            EntityType::Product->value => [
                ['key' => 'active', 'label' => 'Ativo', 'color' => 'green', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'inactive', 'label' => 'Inativo', 'color' => 'gray', 'sort_order' => 2],
            ],
            EntityType::Asset->value => [
                ['key' => 'available', 'label' => 'Disponível', 'color' => 'green', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'reserved', 'label' => 'Reservado', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'allocated', 'label' => 'Alocado', 'color' => 'indigo', 'sort_order' => 3],
                ['key' => 'with_client', 'label' => 'Com cliente', 'color' => 'blue', 'sort_order' => 4],
                ['key' => 'maintenance', 'label' => 'Manutenção', 'color' => 'amber', 'sort_order' => 5],
                ['key' => 'sold', 'label' => 'Vendido', 'color' => 'gray', 'blocks_editing' => true, 'sort_order' => 6],
            ],
            EntityType::CommercialDocument->value => [
                ['key' => 'draft', 'label' => 'Rascunho', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'approved', 'label' => 'Aprovado', 'color' => 'green', 'affects_financial' => true, 'affects_stock' => true, 'sort_order' => 3],
                ['key' => 'active', 'label' => 'Ativo', 'color' => 'green', 'affects_financial' => true, 'affects_stock' => true, 'sort_order' => 4],
                ['key' => 'completed', 'label' => 'Concluído', 'color' => 'blue', 'sort_order' => 5],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 6],
            ],
            EntityType::Quotation->value => [
                ['key' => 'draft', 'label' => 'Em aberto', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'approved', 'label' => 'Aprovado', 'color' => 'green', 'sort_order' => 3],
                ['key' => 'completed', 'label' => 'Finalizado', 'color' => 'blue', 'sort_order' => 4],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 5],
            ],
            EntityType::Rental->value => [
                ['key' => 'draft', 'label' => 'Em aberto', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'active', 'label' => 'Ativo', 'color' => 'green', 'affects_financial' => true, 'affects_stock' => true, 'sort_order' => 2],
                ['key' => 'completed', 'label' => 'Finalizado', 'color' => 'blue', 'blocks_editing' => true, 'sort_order' => 3],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 4],
                ['key' => 'negotiation', 'label' => 'Em negociação', 'color' => 'gray', 'sort_order' => 10],
                ['key' => 'pending', 'label' => 'Aguardando aprovação', 'color' => 'amber', 'sort_order' => 11],
                ['key' => 'approved', 'label' => 'Aprovada', 'color' => 'blue', 'sort_order' => 12],
                ['key' => 'pending_signature', 'label' => 'Aguardando assinatura', 'color' => 'amber', 'sort_order' => 13],
                ['key' => 'signed', 'label' => 'Assinada', 'color' => 'blue', 'sort_order' => 14],
                ['key' => 'reserved', 'label' => 'Reservada', 'color' => 'indigo', 'sort_order' => 15],
                ['key' => 'in_preparation', 'label' => 'Em preparação', 'color' => 'indigo', 'sort_order' => 16],
                ['key' => 'partially_shipped', 'label' => 'Parcialmente enviada', 'color' => 'indigo', 'sort_order' => 17],
                ['key' => 'partially_returned', 'label' => 'Parcialmente retornada', 'color' => 'green', 'sort_order' => 18],
                ['key' => 'renewing', 'label' => 'Em renovação', 'color' => 'blue', 'sort_order' => 19],
                ['key' => 'reversed', 'label' => 'Estornada', 'color' => 'red', 'blocks_editing' => true, 'show_in_listing' => false, 'sort_order' => 20],
            ],
            EntityType::Sale->value => [
                ['key' => 'draft', 'label' => 'Em aberto', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'approved', 'label' => 'Aprovada', 'color' => 'green', 'affects_financial' => true, 'affects_stock' => true, 'sort_order' => 3],
                ['key' => 'completed', 'label' => 'Finalizada', 'color' => 'blue', 'sort_order' => 4],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 5],
            ],
            EntityType::Purchase->value => [
                ['key' => 'draft', 'label' => 'Em aberto', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Em andamento', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'approved', 'label' => 'Confirmada', 'color' => 'green', 'affects_stock' => true, 'affects_financial' => true, 'sort_order' => 3],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 4],
            ],
            EntityType::PurchaseQuote->value => [
                ['key' => 'draft', 'label' => 'Em aberto', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'approved', 'label' => 'Aprovada', 'color' => 'green', 'sort_order' => 3],
                ['key' => 'completed', 'label' => 'Finalizada', 'color' => 'blue', 'sort_order' => 4],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 5],
            ],
            EntityType::ServiceOrder->value => [
                ['key' => 'open', 'label' => 'Em aberto', 'color' => 'amber', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'in_progress', 'label' => 'Em andamento', 'color' => 'blue', 'sort_order' => 2],
                ['key' => 'waiting_parts', 'label' => 'Aguardando peças', 'color' => 'indigo', 'sort_order' => 3],
                ['key' => 'completed', 'label' => 'Concretizada', 'color' => 'green', 'affects_stock' => true, 'affects_financial' => true, 'sort_order' => 4],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 5],
            ],
            EntityType::Contract->value => [
                ['key' => 'draft', 'label' => 'Em aberto', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'active', 'label' => 'Ativo', 'color' => 'green', 'sort_order' => 2],
                ['key' => 'completed', 'label' => 'Finalizado', 'color' => 'blue', 'sort_order' => 3],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 4],
            ],
            EntityType::Ticket->value => [
                ['key' => 'open', 'label' => 'Aberto', 'color' => 'blue', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'in_progress', 'label' => 'Em atendimento', 'color' => 'indigo', 'sort_order' => 2],
                ['key' => 'waiting', 'label' => 'Aguardando', 'color' => 'amber', 'sort_order' => 3],
                ['key' => 'resolved', 'label' => 'Resolvido', 'color' => 'green', 'sort_order' => 4],
                ['key' => 'closed', 'label' => 'Encerrado', 'color' => 'gray', 'blocks_editing' => true, 'sort_order' => 5],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 6],
            ],
            EntityType::FinancialTitle->value => [
                ['key' => 'open', 'label' => 'Em aberto', 'color' => 'indigo', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'partial', 'label' => 'Parcial', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'paid', 'label' => 'Confirmado', 'color' => 'green', 'affects_financial' => true, 'sort_order' => 3],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'blocks_editing' => true, 'show_in_listing' => false, 'sort_order' => 4],
            ],
            EntityType::BillingCycle->value => [
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'invoiced', 'label' => 'Faturado', 'color' => 'green', 'affects_financial' => true, 'sort_order' => 2],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'gray', 'blocks_editing' => true, 'sort_order' => 3],
            ],
            EntityType::Shipment->value => [
                ['key' => 'draft', 'label' => 'Rascunho', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'scheduled', 'label' => 'Agendado', 'color' => 'blue', 'sort_order' => 3],
                ['key' => 'shipped', 'label' => 'Enviado', 'color' => 'green', 'sort_order' => 4],
                ['key' => 'in_transit', 'label' => 'Em transporte', 'color' => 'indigo', 'sort_order' => 5],
                ['key' => 'delivered', 'label' => 'Entregue', 'color' => 'green', 'sort_order' => 6],
                ['key' => 'completed', 'label' => 'Concluído', 'color' => 'green', 'sort_order' => 7],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'gray', 'blocks_editing' => true, 'sort_order' => 8],
            ],
            EntityType::StockReturn->value => [
                ['key' => 'scheduled', 'label' => 'Agendado', 'color' => 'blue', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'received', 'label' => 'Recebido', 'color' => 'green', 'sort_order' => 3],
                ['key' => 'in_inspection', 'label' => 'Em vistoria', 'color' => 'indigo', 'sort_order' => 4],
                ['key' => 'completed', 'label' => 'Concluído', 'color' => 'green', 'sort_order' => 5],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'gray', 'blocks_editing' => true, 'sort_order' => 6],
            ],
            EntityType::Inspection->value => [
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'in_progress', 'label' => 'Em andamento', 'color' => 'blue', 'sort_order' => 2],
                ['key' => 'approved', 'label' => 'Aprovada', 'color' => 'green', 'sort_order' => 3],
                ['key' => 'rejected', 'label' => 'Reprovada', 'color' => 'red', 'sort_order' => 4],
            ],
            EntityType::FieldVisit->value => [
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'gray', 'is_default' => true, 'sort_order' => 10],
                ['key' => 'scheduled', 'label' => 'Agendada', 'color' => 'blue', 'sort_order' => 11],
                ['key' => 'en_route', 'label' => 'Em deslocamento', 'color' => 'gray', 'sort_order' => 12],
                ['key' => 'in_progress', 'label' => 'Em andamento', 'color' => 'amber', 'sort_order' => 13],
                ['key' => 'paused', 'label' => 'Pausada', 'color' => 'amber', 'sort_order' => 14],
                ['key' => 'completed', 'label' => 'Concluída', 'color' => 'green', 'blocks_editing' => true, 'sort_order' => 15],
                ['key' => 'impeded', 'label' => 'Impedida', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 16],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'purple', 'blocks_editing' => true, 'sort_order' => 17],
            ],
            EntityType::FieldPending->value => [
                ['key' => 'open', 'label' => 'Aberta', 'color' => 'amber', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'in_progress', 'label' => 'Em tratativa', 'color' => 'blue', 'sort_order' => 2],
                ['key' => 'resolved', 'label' => 'Resolvida', 'color' => 'green', 'blocks_editing' => true, 'sort_order' => 3],
                ['key' => 'cancelled', 'label' => 'Cancelada', 'color' => 'gray', 'blocks_editing' => true, 'sort_order' => 4],
            ],
            EntityType::FieldExpense->value => [
                ['key' => 'draft', 'label' => 'Rascunho', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'submitted', 'label' => 'Enviada', 'color' => 'blue', 'sort_order' => 2],
                ['key' => 'approved', 'label' => 'Aprovada', 'color' => 'green', 'sort_order' => 3],
                ['key' => 'rejected', 'label' => 'Rejeitada', 'color' => 'red', 'sort_order' => 4],
            ],
            EntityType::BankSlip->value => [
                ['key' => 'draft', 'label' => 'Rascunho', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'remitted', 'label' => 'Remessado', 'color' => 'blue', 'sort_order' => 2],
                ['key' => 'registered', 'label' => 'Registrado', 'color' => 'blue', 'sort_order' => 3],
                ['key' => 'write_off_pending', 'label' => 'Pendente baixa no banco', 'color' => 'amber', 'sort_order' => 4],
                ['key' => 'rejected', 'label' => 'Rejeitado', 'color' => 'red', 'sort_order' => 5],
                ['key' => 'paid', 'label' => 'Pago', 'color' => 'green', 'sort_order' => 6],
                ['key' => 'written_off', 'label' => 'Baixado no banco', 'color' => 'gray', 'sort_order' => 7],
                ['key' => 'protested', 'label' => 'Protestado', 'color' => 'amber', 'sort_order' => 8],
                ['key' => 'negativated', 'label' => 'Negativado', 'color' => 'red', 'sort_order' => 9],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'gray', 'sort_order' => 10],
            ],
            EntityType::FiscalDocument->value => [
                ['key' => 'draft', 'label' => 'Rascunho', 'color' => 'gray', 'is_default' => true, 'sort_order' => 1],
                ['key' => 'pending', 'label' => 'Pendente', 'color' => 'amber', 'sort_order' => 2],
                ['key' => 'issued', 'label' => 'Emitida', 'color' => 'blue', 'sort_order' => 3],
                ['key' => 'authorized', 'label' => 'Autorizado', 'color' => 'green', 'sort_order' => 4],
                ['key' => 'rejected', 'label' => 'Rejeitado', 'color' => 'red', 'sort_order' => 5],
                ['key' => 'cancelled', 'label' => 'Cancelado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 6],
                ['key' => 'inutilized', 'label' => 'Inutilizado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 7],
                ['key' => 'denied', 'label' => 'Denegado', 'color' => 'red', 'blocks_editing' => true, 'sort_order' => 8],
                ['key' => 'imported', 'label' => 'Importado', 'color' => 'blue', 'sort_order' => 9],
            ],
        ];
    }
}
