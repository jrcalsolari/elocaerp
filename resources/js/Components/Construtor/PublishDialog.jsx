import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Modal from '@/Components/Modal';
import { useForm } from '@inertiajs/react';

export default function PublishDialog({ page, menuSections = [], open, onClose }) {
    const { data, setData, post, processing, errors } = useForm({
        name: page.name,
        icon: page.icon ?? 'table',
        menu_section: page.menu_section ?? 'Relatórios',
        menu_label: page.menu_label ?? page.name,
        required_permissions: page.required_permissions ?? ['construtor.use'],
    });

    const submit = (event) => {
        event.preventDefault();
        post(route('construtor.studio.publish', page.id), {
            onSuccess: onClose,
        });
    };

    return (
        <Modal show={open} onClose={onClose} maxWidth="lg" usePortal>
            <form onSubmit={submit} className="p-6 space-y-4">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Publicar tela</h2>

                <div>
                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">Nome</label>
                    <input
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                    />
                </div>

                <div>
                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">Ícone (Font Awesome)</label>
                    <input
                        value={data.icon}
                        onChange={(event) => setData('icon', event.target.value)}
                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                    />
                </div>

                <div>
                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">Seção do menu</label>
                    <select
                        value={data.menu_section}
                        onChange={(event) => setData('menu_section', event.target.value)}
                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                    >
                        {menuSections.map((section) => (
                            <option key={section} value={section}>
                                {section}
                            </option>
                        ))}
                    </select>
                </div>

                <div>
                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300">Rótulo no menu</label>
                    <input
                        value={data.menu_label}
                        onChange={(event) => setData('menu_label', event.target.value)}
                        className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                    />
                </div>

                {errors.publish && <p className="text-sm text-red-600">{errors.publish}</p>}

                <div className="flex justify-end gap-2">
                    <SecondaryButton type="button" onClick={onClose}>
                        Cancelar
                    </SecondaryButton>
                    <PrimaryButton type="submit" disabled={processing}>
                        Publicar
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    );
}
