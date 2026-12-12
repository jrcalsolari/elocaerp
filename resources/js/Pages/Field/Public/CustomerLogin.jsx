import { Head, useForm } from '@inertiajs/react';

export default function CustomerLogin() {
    const form = useForm({ email: '', token: '' });

    return (
        <div className="mx-auto max-w-md p-6">
            <Head title="Área do cliente" />
            <h1 className="text-xl font-semibold mb-4">Área do cliente</h1>
            <form onSubmit={(e) => { e.preventDefault(); form.post(route('field.public.customer.authenticate')); }} className="space-y-3">
                <input type="email" placeholder="E-mail cadastrado" className="w-full rounded border p-2" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} required />
                <input placeholder="Token de acesso (link)" className="w-full rounded border p-2" value={form.data.token} onChange={(e) => form.setData('token', e.target.value)} required />
                <button type="submit" className="w-full rounded bg-indigo-600 py-2 text-white">Entrar</button>
            </form>
        </div>
    );
}
