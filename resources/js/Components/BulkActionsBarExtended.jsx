import BulkActionsBar from '@/Components/BulkActionsBar';
import DangerButton from '@/Components/DangerButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { ICONS } from '@/config/icons';

export default function BulkActionsBarExtended({
    count,
    onDelete,
    onClear,
    deleteLabel = 'Excluir selecionados',
    children = null,
}) {
    if (!count) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-2 rounded-md border border-indigo-200 bg-indigo-50 px-3 py-1.5 dark:border-indigo-800 dark:bg-indigo-950/40">
            <span className="text-sm font-medium text-indigo-800 dark:text-indigo-200">
                {count} selecionado{count !== 1 ? 's' : ''}
            </span>
            {children}
            {onDelete && (
                <DangerButton type="button" icon={ICONS.delete} onClick={onDelete} className="!py-1.5 !text-[11px]">
                    {deleteLabel}
                </DangerButton>
            )}
            <SecondaryButton type="button" icon={ICONS.clear} onClick={onClear} className="!py-1.5 !text-[11px]">
                Limpar
            </SecondaryButton>
        </div>
    );
}
