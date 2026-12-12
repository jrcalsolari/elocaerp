<?php

namespace App\Services\Field;

use App\Services\Organization\TenantSettingService;

class FieldModuleRegistry
{
    public const SETTING_PREFIX = 'field.modules.';

    /**
     * @return array<string, array{key: string, label: string, description: string, default: bool}>
     */
    public static function catalog(): array
    {
        return [
            'routing' => [
                'key' => 'routing',
                'label' => 'Roteirização',
                'description' => 'Otimização de rotas para um colaborador.',
                'default' => false,
            ],
            'routing_advanced' => [
                'key' => 'routing_advanced',
                'label' => 'Roteirização avançada',
                'description' => 'Até 50 colaboradores e 500 atividades por otimização.',
                'default' => false,
            ],
            'equipments' => [
                'key' => 'equipments',
                'label' => 'Equipamentos',
                'description' => 'Ativos do cliente com QR Code e histórico.',
                'default' => true,
            ],
            'service_request' => [
                'key' => 'service_request',
                'label' => 'Solicitação de serviços',
                'description' => 'Link público de abertura de chamados.',
                'default' => false,
            ],
            'customer_area' => [
                'key' => 'customer_area',
                'label' => 'Área do cliente',
                'description' => 'Portal com login para solicitantes.',
                'default' => false,
            ],
            'vehicles' => [
                'key' => 'vehicles',
                'label' => 'Veículos',
                'description' => 'Frota operacional, retirada e devolução.',
                'default' => false,
            ],
            'sla' => [
                'key' => 'sla',
                'label' => 'Prazos (SLA)',
                'description' => 'Contratos de resposta, solução e despacho.',
                'default' => true,
            ],
            'stock' => [
                'key' => 'stock',
                'label' => 'Estoque de campo',
                'description' => 'Mochilas, requisições e consumo na visita.',
                'default' => false,
            ],
            'activity_plans' => [
                'key' => 'activity_plans',
                'label' => 'Planos de atividades',
                'description' => 'Importação e planos de manutenção.',
                'default' => false,
            ],
            'territories' => [
                'key' => 'territories',
                'label' => 'Territórios',
                'description' => 'Restringe visão por região.',
                'default' => false,
            ],
            'templates' => [
                'key' => 'templates',
                'label' => 'Modelos de documentos',
                'description' => 'Modelos PDF da O.S.',
                'default' => false,
            ],
        ];
    }

    public function __construct(private readonly TenantSettingService $settings) {}

    public function isEnabled(string $moduleKey): bool
    {
        $key = self::SETTING_PREFIX.$moduleKey;

        $value = $this->settings->get($key);

        if ($value === null) {
            return (bool) (self::catalog()[$moduleKey]['default'] ?? false);
        }

        return (bool) $value;
    }

    /**
     * @return array<string, bool>
     */
    public function all(): array
    {
        $result = [];

        foreach (self::catalog() as $module) {
            $result[$module['key']] = $this->isEnabled($module['key']);
        }

        return $result;
    }

    /**
     * @param  array<string, bool>  $modules
     */
    public function sync(array $modules): void
    {
        foreach (self::catalog() as $module) {
            $key = $module['key'];
            if (array_key_exists($key, $modules)) {
                $this->settings->set(self::SETTING_PREFIX.$key, (bool) $modules[$key]);
            }
        }
    }
}
