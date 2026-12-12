<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Commercial\RentalStateMachine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TransitionRentalRequest extends FormRequest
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
            'status' => ['required', 'string', 'max:50'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var CommercialDocument|null $document */
            $document = $this->route('commercialDocument');

            if (! $document || $document->type !== CommercialDocumentType::Rental) {
                $validator->errors()->add('status', 'Documento informado não é uma locação.');

                return;
            }

            $target = (string) $this->input('status');
            $available = collect(app(RentalStateMachine::class)->availableTransitions($document))
                ->pluck('value');

            if (! $available->contains($target)) {
                $validator->errors()->add('status', 'Transição inválida para a situação atual.');
            }
        });
    }
}
