import { Head, useForm, usePage } from '@inertiajs/react';

export default function ServiceRequest({ token }) {
    const form = useForm({ name: '', email: '', phone: '', description: '' });
    const flash = usePage().props.flash;

    const submit = (e) => {
        e.preventDefault();
        form.post(route('field.public.submit', token));
    };

    return (
        <div className="mx-auto max-w-lg p-6">
            <Head title="Solicitação de serviço" />
            <h1 className="text-xl font-semibold mb-4">Solicitar serviço</h1>
            {flash?.success && <p className="mb-4 text-green-700">{flash.success}</p>}
            <form onSubmit={submit} className="space-y-3">
                <input className="w-full rounded border p-2" placeholder="Seu nome" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} required />
                <input className="w-full rounded border p-2" placeholder="E-mail" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                <input className="w-full rounded border p-2" placeholder="Telefone" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />
                <textarea className="w-full rounded border p-2" rows={5} placeholder="Descreva o serviço" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} required />
                <button type="submit" className="rounded bg-indigo-600 px-4 py-2 text-white" disabled={form.processing}>Enviar</button>
            </form>
        </div>
    );
}
