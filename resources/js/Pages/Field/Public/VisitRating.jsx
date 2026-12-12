import { Head, useForm } from '@inertiajs/react';

export default function VisitRating({ token }) {
    const form = useForm({ stars: 5, comments: '' });

    return (
        <>
            <Head title="Avaliar atendimento" />
            <div className="mx-auto max-w-md space-y-4 p-6">
                <h1 className="text-xl font-semibold">Como foi o atendimento?</h1>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(route('field.public.rating.store', token));
                    }}
                    className="space-y-4"
                >
                    <label className="block text-sm">
                        Nota (1–5)
                        <input
                            type="number"
                            min={1}
                            max={5}
                            className="mt-1 w-full rounded border px-2 py-1"
                            value={form.data.stars}
                            onChange={(e) => form.setData('stars', Number(e.target.value))}
                        />
                    </label>
                    <label className="block text-sm">
                        Comentário
                        <textarea
                            className="mt-1 w-full rounded border px-2 py-1"
                            rows={4}
                            value={form.data.comments}
                            onChange={(e) => form.setData('comments', e.target.value)}
                        />
                    </label>
                    <button type="submit" className="rounded bg-blue-600 px-4 py-2 text-white" disabled={form.processing}>
                        Enviar avaliação
                    </button>
                </form>
            </div>
        </>
    );
}
