<?php

namespace App\Http\Requests\Status;

use App\Support\Status\StatusModuleRegistry;
use App\Support\Status\StatusPermissionMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mudança de situação pela rota genérica. Autoriza com a permissão de alterar o registro
 * (a mesma da tela dele); as regras do workflow ficam no StatusWorkflowService.
 */
class TransitionStatusRequest extends FormRequest
{
    private ?Model $resolvedRecord = null;

    public function authorize(): bool
    {
        $record = $this->record();

        if ($record === null) {
            return true;
        }

        $permission = app(StatusPermissionMap::class)->updatePermissionFor($record);

        return $permission !== null && (bool) $this->user()?->can($permission);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entity_type' => ['required', 'string', Rule::in(array_keys(app(StatusModuleRegistry::class)->all()))],
            'record_id' => ['required', 'string', 'max:64'],
            'to' => ['required', 'string', 'max:64'],
            'transition_id' => ['nullable', 'string', 'max:64'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'fields' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'to' => 'situação de destino',
            'comment' => 'comentário',
        ];
    }

    public function after(): array
    {
        return [
            function ($validator) {
                if ($this->filled(['entity_type', 'record_id']) && $this->record() === null) {
                    $validator->errors()->add('record_id', 'Registro não encontrado.');
                }
            },
        ];
    }

    public function record(): ?Model
    {
        if ($this->resolvedRecord !== null || ! $this->filled(['entity_type', 'record_id'])) {
            return $this->resolvedRecord;
        }

        return $this->resolvedRecord = app(StatusModuleRegistry::class)
            ->findRecord((string) $this->input('entity_type'), (string) $this->input('record_id'));
    }
}
