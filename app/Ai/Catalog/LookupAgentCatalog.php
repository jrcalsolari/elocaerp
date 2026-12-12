<?php

namespace App\Ai\Catalog;

use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\SalesChannel;
use InvalidArgumentException;

final class LookupAgentCatalog
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'contact-types' => $this->contactTypes(),
            'address-types' => $this->addressTypes(),
            'partner-origins' => $this->partnerOrigins(),
            'partner-classifications' => $this->partnerClassifications(),
            'sales-channels' => $this->salesChannels(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function get(string $key): array
    {
        $definitions = $this->definitions();

        if (! isset($definitions[$key])) {
            throw new InvalidArgumentException("Lookup desconhecido: {$key}");
        }

        return $definitions[$key];
    }

    public function resolveKeyFromRoute(?string $route): ?string
    {
        if (! is_string($route) || $route === '') {
            return null;
        }

        foreach ($this->definitions() as $key => $definition) {
            $indexRoute = $definition['route'] ?? null;

            if ($route === $indexRoute || str_starts_with($route, str_replace('.index', '.', (string) $indexRoute))) {
                return $key;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function contactTypes(): array
    {
        return [
            'key' => 'contact-types',
            'route' => 'settings.contact-types.index',
            'model' => ContactType::class,
            'table' => 'contact_types',
            'entity_type' => 'contact_type',
            'entity_id_key' => 'contact_type_id',
            'label' => 'Tipos de contato',
            'entity_label' => 'tipo de contato',
            'permissions' => [
                'view' => 'partners.view',
                'create' => 'partners.create',
                'update' => 'partners.update',
                'delete' => 'partners.delete',
            ],
            'fields' => [
                'name' => 'Nome (obrigatório, único)',
                'active' => 'Ativo (padrão true)',
            ],
            'suggestions' => [
                'Crie o tipo Comercial',
                'Liste os tipos de contato',
                'Desative o tipo Financeiro',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function addressTypes(): array
    {
        return [
            'key' => 'address-types',
            'route' => 'settings.address-types.index',
            'model' => AddressType::class,
            'table' => 'address_types',
            'entity_type' => 'address_type',
            'entity_id_key' => 'address_type_id',
            'label' => 'Tipos de endereço',
            'entity_label' => 'tipo de endereço',
            'permissions' => [
                'view' => 'partners.view',
                'create' => 'partners.create',
                'update' => 'partners.update',
                'delete' => 'partners.delete',
            ],
            'fields' => [
                'name' => 'Nome (obrigatório, único)',
                'active' => 'Ativo (padrão true)',
                'is_primary' => 'Tipo principal — só um por tenant; não pode excluir o principal',
            ],
            'suggestions' => [
                'Crie o tipo Entrega',
                'Liste os tipos de endereço',
                'Marque Cobrança como principal',
            ],
            'rules' => [
                'is_primary' => 'Ao marcar um tipo como principal, os demais são desmarcados. Não é possível excluir ou desmarcar o único principal.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function partnerOrigins(): array
    {
        return [
            'key' => 'partner-origins',
            'route' => 'settings.partner-origins.index',
            'model' => PartnerOrigin::class,
            'table' => 'partner_origins',
            'entity_type' => 'partner_origin',
            'entity_id_key' => 'partner_origin_id',
            'label' => 'Origens de parceiro',
            'entity_label' => 'origem de parceiro',
            'permissions' => [
                'view' => 'partners.view',
                'create' => 'partners.create',
                'update' => 'partners.update',
                'delete' => 'partners.delete',
            ],
            'fields' => [
                'name' => 'Nome (obrigatório, único)',
                'active' => 'Ativo (padrão true)',
            ],
            'suggestions' => [
                'Crie a origem Indicação',
                'Liste as origens cadastradas',
                'Desative a origem Feira/evento',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function partnerClassifications(): array
    {
        return [
            'key' => 'partner-classifications',
            'route' => 'settings.partner-classifications.index',
            'model' => PartnerClassification::class,
            'table' => 'partner_classifications',
            'entity_type' => 'partner_classification',
            'entity_id_key' => 'partner_classification_id',
            'label' => 'Classificações de parceiro',
            'entity_label' => 'classificação de parceiro',
            'permissions' => [
                'view' => 'partners.view',
                'create' => 'partners.create',
                'update' => 'partners.update',
                'delete' => 'partners.delete',
            ],
            'fields' => [
                'name' => 'Nome (obrigatório, único)',
                'active' => 'Ativo (padrão true)',
            ],
            'suggestions' => [
                'Crie a classificação Premium',
                'Liste as classificações',
                'Renomeie a classificação A para Estratégico',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function salesChannels(): array
    {
        return [
            'key' => 'sales-channels',
            'route' => 'settings.sales-channels.index',
            'model' => SalesChannel::class,
            'table' => 'sales_channels',
            'entity_type' => 'sales_channel',
            'entity_id_key' => 'sales_channel_id',
            'label' => 'Canais de venda',
            'entity_label' => 'canal de venda',
            'permissions' => [
                'view' => 'commercial.documents.view',
                'create' => 'commercial.documents.create',
                'update' => 'commercial.documents.update',
                'delete' => 'commercial.documents.delete',
            ],
            'fields' => [
                'name' => 'Nome (obrigatório, único)',
                'active' => 'Ativo (padrão true)',
            ],
            'suggestions' => [
                'Crie o canal WhatsApp',
                'Liste os canais de venda',
                'Desative o canal Marketplace',
            ],
        ];
    }
}
