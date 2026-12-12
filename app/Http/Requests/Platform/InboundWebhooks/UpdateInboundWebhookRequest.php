<?php

namespace App\Http\Requests\Platform\InboundWebhooks;

class UpdateInboundWebhookRequest extends StoreInboundWebhookRequest
{
    /**
     * Edição parcial: cada aba do modal envia só o que mudou.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        foreach (['name', 'source_system', 'target_key', 'operation_mode'] as $field) {
            $rules[$field] = array_merge(['sometimes'], $rules[$field]);
        }

        return $rules;
    }
}
