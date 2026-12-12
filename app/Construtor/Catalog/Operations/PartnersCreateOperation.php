<?php

namespace App\Construtor\Catalog\Operations;

use App\Construtor\Catalog\Contracts\OperationHandler;
use App\Construtor\Catalog\OperationDefinition;
use App\Enums\PartnerType;
use App\Models\User;
use App\Services\Partner\PartnerService;

class PartnersCreateOperation implements OperationHandler
{
    public static function definition(): OperationDefinition
    {
        return OperationDefinition::action(
            operation: 'partners.create',
            description: 'Cadastra um novo cliente no ERP',
            handler: self::class,
            permission: 'partners.create',
            responseFields: [
                'id' => 'uuid',
                'url' => 'string',
                'message' => 'string',
            ],
            params: [
                'name' => 'string (obrigatório)',
                'trade_name' => 'string (nome fantasia)',
                'email' => 'string',
                'phone' => 'string',
                'document' => 'string (CPF/CNPJ)',
            ],
        );
    }

    public function execute(User $user, array $filters = [], array $params = [], int $page = 1, int $perPage = 15): array
    {
        $params = $this->normalizeParams($params);
        $name = trim((string) ($params['name'] ?? ''));

        if ($name === '') {
            throw new \InvalidArgumentException('Informe o nome do cliente.');
        }

        $partner = app(PartnerService::class)->create([
            'type' => PartnerType::Pf->value,
            'name' => $name,
            'trade_name' => filled($params['trade_name'] ?? null) ? (string) $params['trade_name'] : null,
            'email' => filled($params['email'] ?? null) ? (string) $params['email'] : null,
            'phone' => filled($params['phone'] ?? null) ? (string) $params['phone'] : null,
            'document' => filled($params['document'] ?? null) ? (string) $params['document'] : null,
            'is_client' => true,
            'status' => 'active',
        ]);

        return [
            'id' => $partner->id,
            'url' => route('partners.show', $partner),
            'message' => 'Cliente cadastrado com sucesso.',
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function normalizeParams(array $params): array
    {
        if (filled($params['fantasy_name'] ?? null) && ! filled($params['trade_name'] ?? null)) {
            $params['trade_name'] = $params['fantasy_name'];
        }

        foreach (['cpf', 'cpf_cnpj', 'documento'] as $alias) {
            if (filled($params[$alias] ?? null) && ! filled($params['document'] ?? null)) {
                $params['document'] = $params[$alias];
            }
        }

        return $params;
    }
}
