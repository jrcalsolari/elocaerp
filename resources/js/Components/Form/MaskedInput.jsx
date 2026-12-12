import TextInput from '@/Components/TextInput';
import { applyMask, applyPhoneMask, isPhoneMask } from '@/utils/formErrors';

export default function MaskedInput({
    mask,
    value,
    onChange,
    hasError = false,
    ...props
}) {
    const handleChange = (event) => {
        const masked = isPhoneMask(mask)
            ? applyPhoneMask(event.target.value)
            : applyMask(event.target.value, mask);
        onChange?.({ ...event, target: { ...event.target, value: masked } });
    };

    const displayValue = !mask
        ? (value ?? '')
        : (isPhoneMask(mask) ? applyPhoneMask(value ?? '') : applyMask(value ?? '', mask));

    return (
        <TextInput
            {...props}
            value={displayValue}
            onChange={handleChange}
            hasError={hasError}
        />
    );
}
