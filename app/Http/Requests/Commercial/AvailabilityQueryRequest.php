<?php

namespace App\Http\Requests\Commercial;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Datas da consulta de disponibilidade (matriz, calendário e checagem): formato ISO válido e fim ≥ início.
 * Data inexistente (29/02 em ano comum) ou no formato BR vira erro de validação, nunca 500 nem ajuste silencioso.
 */
class AvailabilityQueryRequest extends FormRequest
{
    /**
     * Erro na listagem volta para a disponibilidade com o período padrão e a mensagem no `errors`.
     *
     * @var string
     */
    protected $redirectRoute = 'availability.index';

    /**
     * QA2-COM-021: o erro volta para a disponibilidade mantendo busca, depósito, visão e ordenação pedidos.
     * Só os campos inválidos saem da URL (caem no período padrão).
     */
    protected function getRedirectUrl(): string
    {
        $invalid = $this->validator?->errors()->keys() ?? [];
        $keep = ['search', 'warehouse_id', 'view', 'sort', 'direction', 'start_date', 'end_date', 'rent_start', 'rent_end', 'month', 'product_id'];
        $query = collect($this->query())
            ->only($keep)
            ->except($invalid)
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->all();

        return route($this->redirectRoute, $query);
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'rent_start' => ['nullable', 'date_format:Y-m-d'],
            'rent_end' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'warehouse_id' => ['nullable', 'uuid'],
            'product_id' => ['nullable', 'string', 'max:64'],
            'except_document_id' => ['nullable', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $errors = $validator->errors();

            foreach ([['start_date', 'end_date', 'O fim do período consultado deve ser igual ou posterior ao início.'], ['rent_start', 'rent_end', 'O fim do período da locação deve ser igual ou posterior ao início.']] as [$startKey, $endKey, $message]) {
                $start = $this->input($startKey);
                $end = $this->input($endKey);

                if (! filled($start) || ! filled($end) || $errors->has($startKey) || $errors->has($endKey)) {
                    continue;
                }

                if ((string) $end < (string) $start) {
                    $validator->errors()->add($endKey, $message);
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.date_format' => 'Informe uma data válida para :attribute.',
            'month.date_format' => 'Informe um mês válido.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'start_date' => 'o início do período consultado',
            'end_date' => 'o fim do período consultado',
            'rent_start' => 'o início da locação',
            'rent_end' => 'o fim da locação',
            'month' => 'o mês',
            'warehouse_id' => 'o depósito',
        ];
    }
}
