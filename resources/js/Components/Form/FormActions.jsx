import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import FormModalFooter from '@/Components/Form/FormModalFooter';
import { useFormModal } from '@/Layouts/FormModalLayout';
import { ICONS } from '@/config/icons';
import { Link } from '@inertiajs/react';

export default function FormActions({
    formId,
    processing = false,
    submitLabel = 'Salvar',
    onCancel,
    cancelHref,
    className = '',
    children,
}) {
    const inModal = Boolean(useFormModal());

    const cancelControl = onCancel ? (
        <SecondaryButton type="button" icon={ICONS.cancel} onClick={onCancel}>
            Cancelar
        </SecondaryButton>
    ) : cancelHref ? (
        <Link href={cancelHref}>
            <SecondaryButton type="button" icon={ICONS.cancel}>Cancelar</SecondaryButton>
        </Link>
    ) : null;

    const buttons = (
        <div className={`flex w-full flex-wrap items-center gap-x-4 gap-y-3 ${children ? 'justify-between' : 'justify-end'}`}>
            {children ? <div className="min-w-0 flex-1">{children}</div> : null}
            <div className="flex shrink-0 flex-wrap items-center justify-end gap-3">
                {cancelControl}
                <PrimaryButton type="submit" form={formId} disabled={processing} icon={ICONS.save}>
                    {submitLabel}
                </PrimaryButton>
            </div>
        </div>
    );

    if (inModal) {
        return <FormModalFooter>{buttons}</FormModalFooter>;
    }

    return (
        <div className={`mt-4 ${className}`.trim()}>
            {buttons}
        </div>
    );
}
