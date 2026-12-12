import DropdownSelect from '@/Components/Form/DropdownSelect';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FlagIcon from '@/Components/Form/FlagIcon';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import MaskedInput from '@/Components/Form/MaskedInput';
import TextInput from '@/Components/TextInput';
import { brazilianStates as catalogBrazilianStates } from '@/config/brazilianStates';
import { codedOptionLabel } from '@/config/formClasses';
import { normalizeAddressType, resolveAddressTypeOptions } from '@/config/constants';
import { useCepLookup } from '@/hooks/useCepLookup';
import { getFieldError, MASKS } from '@/utils/formErrors';
import { ufFlagUrl } from '@/utils/flagAssets';
import { useRef } from 'react';

export default function AddressFields({
    address,
    index,
    onChange,
    onPatch,
    errors = {},
    addressTypes = [],
    brazilianStates = [],
    prefix = 'addresses',
    hideType = false,
}) {
    const field = (key) => `${prefix}.${index}.${key}`;
    const { lookup, loading, lookupError } = useCepLookup();
    const numberInputRef = useRef(null);
    const typeOptions = resolveAddressTypeOptions(addressTypes);
    const typeValue = normalizeAddressType(address.type, addressTypes);
    const states = brazilianStates.length > 0 ? brazilianStates : catalogBrazilianStates;
    const stateValue = (() => {
        const raw = address.state ?? '';
        if (!raw) {
            return '';
        }

        const match = states.find((state) => (
            state.code === raw
            || state.code === String(raw).toUpperCase()
            || state.label === raw
        ));

        return match?.code ?? raw;
    })();

    const handleCepChange = (event) => {
        onChange(index, 'zip_code', event.target.value);
    };

    const handleCepBlur = async () => {
        const cep = address.zip_code;
        if (!cep || cep.replace(/\D/g, '').length !== 8) {
            return;
        }
        const result = await lookup(cep);
        if (result) {
            const patch = {
                street: result.street ?? address.street,
                neighborhood: result.neighborhood ?? address.neighborhood,
                city: result.city ?? address.city,
                state: result.state ?? address.state,
            };

            if (result.ibge_code) {
                patch.ibge_code = result.ibge_code;
            }

            if (result.complement) {
                patch.complement = result.complement;
            }

            if (onPatch) {
                onPatch(index, patch);
            } else {
                Object.entries(patch).forEach(([key, value]) => onChange(index, key, value));
            }

            requestAnimationFrame(() => {
                numberInputRef.current?.focus();
            });
        }
    };

    return (
        <div className="space-y-4">
            <FormGrid>
                <FormField
                    label="CEP"
                    span={2}
                    error={getFieldError(errors, field('zip_code')) || lookupError}
                >
                    <div className="relative">
                        <MaskedInput
                            mask={MASKS.cep}
                            value={address.zip_code ?? ''}
                            onChange={handleCepChange}
                            onBlur={handleCepBlur}
                            hasError={Boolean(getFieldError(errors, field('zip_code')) || lookupError)}
                            className={`block w-full${loading ? ' pr-8' : ''}`}
                            aria-busy={loading}
                        />
                        {loading && (
                            <span className="pointer-events-none absolute inset-y-0 right-2 flex items-center text-indigo-600" aria-hidden>
                                <i className="fa-solid fa-spinner fa-spin" />
                            </span>
                        )}
                    </div>
                </FormField>

                {!hideType && (
                    <FormField label="Tipo" span={2} error={getFieldError(errors, field('type'))}>
                        <EntityRelationField
                            relationKey="addressType"
                            value={typeValue}
                            onChange={(val) => onChange(index, 'type', val)}
                            options={addressTypes}
                            hasError={Boolean(getFieldError(errors, field('type')))}
                        />
                    </FormField>
                )}

                <FormField label="Logradouro" span={hideType ? 10 : 8} error={getFieldError(errors, field('street'))}>
                    <TextInput
                        className="block w-full"
                        value={address.street ?? ''}
                        onChange={(e) => onChange(index, 'street', e.target.value)}
                        hasError={Boolean(getFieldError(errors, field('street')))}
                    />
                </FormField>
            </FormGrid>

            <FormGrid>
                <FormField label="Número" span={2} error={getFieldError(errors, field('number'))}>
                    <TextInput
                        ref={numberInputRef}
                        className="block w-full"
                        value={address.number ?? ''}
                        onChange={(e) => onChange(index, 'number', e.target.value)}
                        hasError={Boolean(getFieldError(errors, field('number')))}
                    />
                </FormField>

                <FormField label="Complemento" span={4} error={getFieldError(errors, field('complement'))}>
                    <TextInput
                        className="block w-full"
                        value={address.complement ?? ''}
                        onChange={(e) => onChange(index, 'complement', e.target.value)}
                        hasError={Boolean(getFieldError(errors, field('complement')))}
                    />
                </FormField>

                <FormField label="Bairro" span={6} error={getFieldError(errors, field('neighborhood'))}>
                    <TextInput
                        className="block w-full"
                        value={address.neighborhood ?? ''}
                        onChange={(e) => onChange(index, 'neighborhood', e.target.value)}
                        hasError={Boolean(getFieldError(errors, field('neighborhood')))}
                    />
                </FormField>
            </FormGrid>

            <FormGrid>
                <FormField label="UF" span={2} error={getFieldError(errors, field('state'))}>
                    <DropdownSelect
                        value={stateValue}
                        onChange={(val) => onChange(index, 'state', val)}
                        hasError={Boolean(getFieldError(errors, field('state')))}
                        allowEmpty
                        emptyLabel="UF"
                        options={states}
                        getOptionValue={(state) => state.code}
                        getOptionLabel={(state) => codedOptionLabel(state.code, state.label)}
                        optionsClassName="min-w-[16rem] max-h-72"
                        renderValue={(state) => (
                            <>
                                <FlagIcon src={ufFlagUrl(state.code)} code={state.code} title={state.label} />
                                <span className="min-w-0 truncate">{codedOptionLabel(state.code, state.label)}</span>
                            </>
                        )}
                        renderOption={(state) => (
                            <>
                                <FlagIcon src={ufFlagUrl(state.code)} code={state.code} title={state.label} />
                                <span>{codedOptionLabel(state.code, state.label)}</span>
                            </>
                        )}
                    />
                </FormField>

                <FormField label="Cidade" span={8} error={getFieldError(errors, field('city'))}>
                    <TextInput
                        className="block w-full"
                        value={address.city ?? ''}
                        onChange={(e) => onChange(index, 'city', e.target.value)}
                        hasError={Boolean(getFieldError(errors, field('city')))}
                    />
                </FormField>

                <FormField label="IBGE" span={2} error={getFieldError(errors, field('ibge_code'))}>
                    <TextInput
                        className="block w-full"
                        value={address.ibge_code ?? ''}
                        onChange={(e) => onChange(index, 'ibge_code', e.target.value)}
                        hasError={Boolean(getFieldError(errors, field('ibge_code')))}
                    />
                </FormField>

                <FormField label="Latitude" span={3} error={getFieldError(errors, field('latitude'))}>
                    <TextInput
                        type="number"
                        step="any"
                        className="block w-full"
                        value={address.latitude ?? ''}
                        onChange={(e) => onChange(index, 'latitude', e.target.value === '' ? null : Number(e.target.value))}
                    />
                </FormField>
                <FormField label="Longitude" span={3} error={getFieldError(errors, field('longitude'))}>
                    <TextInput
                        type="number"
                        step="any"
                        className="block w-full"
                        value={address.longitude ?? ''}
                        onChange={(e) => onChange(index, 'longitude', e.target.value === '' ? null : Number(e.target.value))}
                    />
                </FormField>
            </FormGrid>
        </div>
    );
}
