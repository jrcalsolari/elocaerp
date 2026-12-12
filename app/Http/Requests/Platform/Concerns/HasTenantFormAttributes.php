<?php

namespace App\Http\Requests\Platform\Concerns;

trait HasTenantFormAttributes
{
    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'id' => 'identificador',
            'name' => 'razão social / nome',
            'trade_name' => 'nome fantasia',
            'person_type' => 'tipo de pessoa',
            'document' => 'CPF/CNPJ',
            'phone' => 'telefone',
            'email' => 'e-mail da empresa',
            'address.street' => 'logradouro',
            'address.number' => 'número',
            'address.complement' => 'complemento',
            'address.neighborhood' => 'bairro',
            'address.city' => 'cidade',
            'address.state' => 'UF',
            'address.zip_code' => 'CEP',
            'address.ibge_code' => 'código IBGE',
            'admin_name' => 'nome do administrador',
            'admin_email' => 'e-mail do administrador',
            'admin_password' => 'senha do administrador',
        ];
    }
}
