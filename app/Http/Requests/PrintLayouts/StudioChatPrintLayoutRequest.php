<?php

namespace App\Http\Requests\PrintLayouts;

use Illuminate\Foundation\Http\FormRequest;

class StudioChatPrintLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Mesmo critério dos demais FormRequests de print layouts (settings autenticado).
        // A permissão settings.print_layouts.manage fica no seeder para gates/menu futuros.
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:4000'],
            'design' => ['required', 'array'],
            'design.version' => ['required', 'integer'],
            'design.page' => ['required', 'array'],
            'design.header' => ['required', 'array'],
            'design.footer' => ['required', 'array'],
            'design.body' => ['required', 'array'],
            'conversation_id' => ['nullable', 'uuid'],
            'selected_block_id' => ['nullable', 'string', 'max:64'],
            'active_region' => ['nullable', 'string', 'in:body,header,footer,absolutes'],
            'active_variant' => ['nullable', 'string', 'in:default,first,odd,even'],
        ];
    }
}
