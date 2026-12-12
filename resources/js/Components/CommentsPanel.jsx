import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import { useConfirm } from '@/Components/ConfirmDialog';
import TextInput from '@/Components/TextInput';
import { router, useForm } from '@inertiajs/react';

export default function CommentsPanel({ commentableType, commentableId, comments = [], storeRoute }) {
    const form = useForm({ body: '' });
    const confirm = useConfirm();

    const submit = (e) => {
        e.preventDefault();
        form.post(storeRoute, {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    };

    const removeComment = async (commentId) => {
        const accepted = await confirm({
            title: 'Remover comentário?',
            message: 'Esta ação não pode ser desfeita.',
            confirmLabel: 'Remover',
        });

        if (!accepted) {
            return;
        }

        router.delete(route('comments.destroy', commentId), { preserveScroll: true });
    };

    return (
        <div className="space-y-4">
            <form onSubmit={submit} className="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                <InputLabel value="Novo comentário" />
                <textarea
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                    rows={3}
                    className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                    placeholder="Registre uma observação sobre este parceiro..."
                    required
                />
                <div className="mt-2 flex justify-end">
                    <PrimaryButton disabled={form.processing} type="submit">
                        Comentar
                    </PrimaryButton>
                </div>
            </form>

            {comments.length === 0 ? (
                <p className="text-center text-sm text-gray-500">Nenhum comentário ainda.</p>
            ) : (
                <ul className="space-y-3">
                    {comments.map((comment) => (
                        <li
                            key={comment.id}
                            className="rounded-lg border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="text-xs font-medium text-gray-500">
                                        {comment.user_name || 'Usuário'} ·{' '}
                                        {new Date(comment.created_at).toLocaleString('pt-BR')}
                                    </p>
                                    <p className="mt-1 whitespace-pre-wrap text-sm text-gray-800 dark:text-gray-100">
                                        {comment.body}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => removeComment(comment.id)}
                                    className="text-xs text-red-600 hover:text-red-800"
                                >
                                    Excluir
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
