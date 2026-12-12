<?php

namespace App\Http\Requests\Operation;

use App\Enums\TicketCategory;
use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreTicketRequest extends FormRequest
{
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
            'branch_id' => ['required', 'uuid', 'exists:branches,id'],
            'partner_id' => ['required', 'uuid', 'exists:partners,id'],
            'parent_id' => ['nullable', 'uuid', 'exists:commercial_documents,id'],
            'asset_id' => ['nullable', 'uuid', 'exists:assets,id'],
            'product_id' => ['nullable', 'uuid', 'exists:products,id'],
            'operational_commitment_id' => ['nullable', 'uuid', 'exists:commercial_documents,id'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'category' => ['nullable', new Enum(TicketCategory::class)],
            'priority' => ['nullable', new Enum(TicketPriority::class)],
            'channel' => ['nullable', new Enum(TicketChannel::class)],
            'assigned_to' => ['nullable', 'uuid', 'exists:users,id'],
            'requester_name' => ['nullable', 'string', 'max:255'],
            'requester_email' => ['nullable', 'email', 'max:255'],
            'files' => ['nullable', 'array', 'max:20'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,csv,txt,zip'],
        ];
    }
}
