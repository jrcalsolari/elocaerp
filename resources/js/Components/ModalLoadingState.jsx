import FormModalLayout from '@/Layouts/FormModalLayout';

export default function ModalLoadingState({ title = 'Carregando...', onClose, zIndex = 200, tourOverlay = null }) {
    return (
        <FormModalLayout title={title} onClose={onClose} zIndex={zIndex} tourOverlay={tourOverlay}>
            <div className="flex items-center justify-center gap-2 py-16 text-sm text-gray-500 dark:text-gray-400">
                <i className="fa-solid fa-spinner fa-spin" aria-hidden />
                Carregando dados...
            </div>
        </FormModalLayout>
    );
}
