<?php

namespace App\Http\Requests\Partner\Concerns;

use App\Support\Partner\PrimaryCollection;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

trait ValidatesPartnerPrimaryCollections
{
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $data = $validator->getData();

            $this->validatePrimaryCollection(
                $validator,
                $data['addresses'] ?? null,
                'addresses',
                [PrimaryCollection::class, 'isFilledAddress'],
                'Só é permitido um endereço principal.',
                'Informe um endereço principal antes de cadastrar outros endereços.',
            );

            $this->validatePrimaryCollection(
                $validator,
                $data['contacts'] ?? null,
                'contacts',
                [PrimaryCollection::class, 'isFilledContact'],
                'Só é permitido um contato principal.',
                'Informe um contato principal antes de cadastrar outros contatos.',
            );

            $this->validatePrimaryCollection(
                $validator,
                $data['bank_accounts'] ?? null,
                'bank_accounts',
                [PrimaryCollection::class, 'isFilledBankAccount'],
                'Só é permitida uma conta bancária principal.',
                'Informe uma conta bancária principal antes de cadastrar outras contas.',
            );

            if ($validator->errors()->has('name') && ! $validator->errors()->has('legal_name')) {
                foreach ($validator->errors()->get('name') as $message) {
                    $validator->errors()->add('legal_name', $message);
                }
            }
        });
    }

    /**
     * @param  callable(array<string, mixed>): bool  $isFilled
     */
    protected function validatePrimaryCollection(
        Validator $validator,
        mixed $items,
        string $attribute,
        callable $isFilled,
        string $singlePrimaryMessage,
        string $primaryBeforeSecondaryMessage,
    ): void {
        if (! is_array($items)) {
            return;
        }

        try {
            PrimaryCollection::assertSinglePrimary($items, $attribute, $singlePrimaryMessage);
            PrimaryCollection::assertPrimaryBeforeSecondary($items, $isFilled, $attribute, $primaryBeforeSecondaryMessage);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add($key, $message);
                }
            }
        }
    }
}
